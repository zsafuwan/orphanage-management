<?php

namespace Tests\Feature;

use App\Services\LocalBackupStore;
use App\Services\WelfareRequestRecords;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DirectorInventoryApprovalTest extends TestCase
{
    private ?string $originalBackup = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.billplz.sandbox' => true,
            'services.billplz.api_key' => 'test-billplz-api-key',
            'services.billplz.collection_id' => 'testcol1',
            'services.billplz.x_signature_key' => '',
        ]);

        // Keep tests offline from remote SQL Server while exercising LocalBackupStore failover
        $this->app->bind(WelfareRequestRecords::class, function () {
            return new class extends WelfareRequestRecords
            {
                public function query(string $sql, array $params = []): array
                {
                    throw new RuntimeException('Offline SQL Server stub for feature tests.');
                }

                public function statement(string $sql, array $params = []): int
                {
                    throw new RuntimeException('Offline SQL Server stub for feature tests.');
                }
            };
        });

        $path = LocalBackupStore::path(WelfareRequestRecords::BACKUP_KEY);
        $this->originalBackup = is_file($path) ? file_get_contents($path) : null;

        LocalBackupStore::write(WelfareRequestRecords::BACKUP_KEY, WelfareRequestRecords::defaultSnapshot());
    }

    protected function tearDown(): void
    {
        $path = LocalBackupStore::path(WelfareRequestRecords::BACKUP_KEY);
        if ($this->originalBackup === null) {
            @unlink($path);
        } else {
            @file_put_contents($path, $this->originalBackup);
        }

        parent::tearDown();
    }

    public function test_director_inventory_approval_is_final_without_forwarding_to_admin(): void
    {
        $res = $this->postJson('/welfare-data/decision', [
            'request_id' => 1,
            'stage' => 'director_inventory',
            'decision' => 'Approved',
            'approved_by' => 'Sister Sarah (Orphanage Director)',
            'funding_source' => 'Central Storeroom Inventory Allocation',
            'remarks' => 'Approved for immediate inventory restock.',
        ]);

        $res->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('request.Status', 'Director Approved');

        $snapshot = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $req1 = collect($snapshot['welfare-request'])->firstWhere('Request_Id', 1);
        $this->assertSame('Director Approved', $req1['Status']);

        $item1 = collect($snapshot['request-item'])->firstWhere('Request_Id', 1);
        $this->assertSame(10, (int) $item1['Quantity_Approved']);
        $this->assertSame(0, (int) $item1['Quantity_Fulfilled']);

        $approval = collect($snapshot['approval-history'])
            ->where('Request_Id', 1)
            ->firstWhere('Decision', 'Director Approved');
        $this->assertNotNull($approval);
    }

    public function test_admin_approval_and_billplz_payment_reject_director_approved_inventory_requests(): void
    {
        Http::fake();

        $this->postJson('/welfare-data/decision', [
            'request_id' => 1,
            'stage' => 'director_inventory',
            'decision' => 'Approved',
            'approved_by' => 'Sister Sarah (Orphanage Director)',
        ])->assertOk();

        $this->postJson('/welfare-data/decision', [
            'request_id' => 1,
            'stage' => 'admin',
            'decision' => 'Approved',
            'approved_by' => 'Sister Grace (Orphanage Admin)',
        ])->assertStatus(422);

        $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 1,
            'ticket_id' => 'WR-2026-001',
            'amount' => 150.00,
        ])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_welfare_support_director_approval_still_forwards_to_pending_admin(): void
    {
        $res = $this->postJson('/welfare-data/decision', [
            'request_id' => 4,
            'stage' => 'director',
            'decision' => 'Approved',
            'approved_by' => 'Sister Sarah (Orphanage Director)',
            'remarks' => 'Forwarded to Admin for welfare budget release.',
        ]);

        $res->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('request.Status', 'Pending Admin');
    }
}
