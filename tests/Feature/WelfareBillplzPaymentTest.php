<?php

namespace Tests\Feature;

use App\Services\LocalBackupStore;
use App\Services\WelfareRequestRecords;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WelfareBillplzPaymentTest extends TestCase
{
    private array $backupSnapshots = [];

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

        foreach ([WelfareRequestRecords::BACKUP_KEY, 'billplz_welfare_transactions'] as $key) {
            $path = LocalBackupStore::path($key);
            $this->backupSnapshots[$key] = is_file($path) ? file_get_contents($path) : null;
        }

        $defaults = WelfareRequestRecords::defaultSnapshot();
        LocalBackupStore::write(WelfareRequestRecords::BACKUP_KEY, $defaults);
        LocalBackupStore::write('billplz_welfare_transactions', ['bills' => []]);
    }

    protected function tearDown(): void
    {
        foreach ($this->backupSnapshots as $key => $original) {
            $path = LocalBackupStore::path($key);
            if ($original === null) {
                @unlink($path);
            } else {
                @file_put_contents($path, $original);
            }
        }

        parent::tearDown();
    }

    public function test_pending_director_request_is_rejected_for_admin_payment(): void
    {
        Http::fake();

        $response = $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 1,
            'ticket_id' => 'WR-2026-001',
            'amount' => 150.00,
            'title' => 'Beras 10KG Supply',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Director approval is required before Admin can approve and pay this request.');

        Http::assertNothingSent();
    }

    public function test_pending_admin_request_creates_billplz_bill_with_exact_sen_amount_and_stays_pending(): void
    {
        Http::fake([
            'https://www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'bpzwr1001',
                'collection_id' => 'testcol1',
                'paid' => false,
                'state' => 'due',
                'amount' => 12000,
                'url' => 'https://www.billplz-sandbox.com/bills/bpzwr1001',
            ], 200),
        ]);

        $response = $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 3,
            'ticket_id' => 'WR-2026-003',
            'amount' => 120.00,
            'title' => 'Susu Tepung (8 units)',
            'beneficiary_name' => 'Rumah Anak Yatim Kasih',
            'approved_by' => 'Sister Grace (Orphanage Admin)',
            'funding_source' => 'General Orphanage Welfare Allocation',
            'remarks' => 'Approved by Admin and paid via Billplz payment gateway.',
        ]);

        $response->assertOk()
            ->assertJson([
                'bill_id' => 'bpzwr1001',
                'bill_url' => 'https://www.billplz-sandbox.com/bills/bpzwr1001',
                'amount_rm' => 120.0,
                'ticket_id' => 'WR-2026-003',
            ]);

        Http::assertSent(function (HttpClientRequest $req) {
            return $req->url() === 'https://www.billplz-sandbox.com/api/v3/bills'
                && (int) $req['amount'] === 12000
                && $req['collection_id'] === 'testcol1'
                && $req['reference_1'] === 'WR-2026-003'
                && (string) $req['reference_2'] === '3'
                && str_contains((string) $req['redirect_url'], '/payments/billplz/welfare/redirect')
                && str_contains((string) $req['callback_url'], '/payments/billplz/welfare/callback');
        });

        $welfare = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $req3 = collect($welfare['welfare-request'])->firstWhere('Request_Id', 3);
        $this->assertSame('Pending Admin', $req3['Status']);
    }

    public function test_unpaid_billplz_redirect_keeps_welfare_request_pending_admin(): void
    {
        Http::fake([
            'https://www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'bpzwr1002',
                'collection_id' => 'testcol1',
                'paid' => false,
                'state' => 'due',
                'amount' => 12000,
                'url' => 'https://www.billplz-sandbox.com/bills/bpzwr1002',
            ], 200),
            'https://www.billplz-sandbox.com/api/v3/bills/bpzwr1002' => Http::response([
                'id' => 'bpzwr1002',
                'collection_id' => 'testcol1',
                'paid' => false,
                'state' => 'due',
                'amount' => 12000,
                'reference_1' => 'WR-2026-003',
                'reference_2' => '3',
            ], 200),
        ]);

        $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 3,
            'ticket_id' => 'WR-2026-003',
            'amount' => 120.00,
            'title' => 'Susu Tepung (8 units)',
        ])->assertOk();

        $redirectRes = $this->get('/payments/billplz/welfare/redirect?billplz[id]=bpzwr1002&billplz[paid]=false');
        $redirectRes->assertRedirect(route('welfare-requests'));
        $redirectRes->assertSessionHas('welfare_payment_status.paid', false);

        $welfare = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $req3 = collect($welfare['welfare-request'])->firstWhere('Request_Id', 3);
        $this->assertSame('Pending Admin', $req3['Status']);
    }

    public function test_paid_billplz_redirect_and_repeat_callback_finalize_approval_idempotently(): void
    {
        Http::fake([
            'https://www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'bpzwr1003',
                'collection_id' => 'testcol1',
                'paid' => false,
                'state' => 'due',
                'amount' => 12000,
                'url' => 'https://www.billplz-sandbox.com/bills/bpzwr1003',
            ], 200),
            'https://www.billplz-sandbox.com/api/v3/bills/bpzwr1003' => Http::response([
                'id' => 'bpzwr1003',
                'collection_id' => 'testcol1',
                'paid' => true,
                'state' => 'paid',
                'amount' => 12000,
                'name' => 'Sister Grace (Orphanage Admin)',
                'reference_1' => 'WR-2026-003',
                'reference_2' => '3',
                'paid_at' => '2026-12-07 10:40:00',
            ], 200),
        ]);

        $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 3,
            'ticket_id' => 'WR-2026-003',
            'amount' => 120.00,
            'title' => 'Susu Tepung (8 units)',
            'approved_by' => 'Sister Grace (Orphanage Admin)',
            'funding_source' => 'General Orphanage Welfare Allocation',
        ])->assertOk();

        $redirectRes = $this->get('/payments/billplz/welfare/redirect?billplz[id]=bpzwr1003&billplz[paid]=true');
        $redirectRes->assertRedirect(route('welfare-requests'));
        $redirectRes->assertSessionHas('welfare_payment_status.paid', true);
        $redirectRes->assertSessionHas('welfare_payment_status.receipt_ref', 'BPZ-WR-BPZWR1003');

        $welfare = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $req3 = collect($welfare['welfare-request'])->firstWhere('Request_Id', 3);
        $this->assertSame('Approved', $req3['Status']);

        $adminApprovals = collect($welfare['approval-history'])
            ->where('Request_Id', 3)
            ->where('Decision', 'Admin Approved');
        $this->assertCount(1, $adminApprovals);

        $notifWithRef = collect($welfare['notification'])->first(function ($n) {
            return str_contains((string) ($n['Message'] ?? ''), 'BPZ-WR-BPZWR1003');
        });
        $this->assertNotNull($notifWithRef);

        // Repeat webhook callback must be idempotent (no duplicate Approval_History row)
        $this->post('/payments/billplz/welfare/callback', [
            'id' => 'bpzwr1003',
            'paid' => 'true',
            'amount' => '12000',
        ])->assertOk();

        $welfareAfterCallback = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $adminApprovalsAfter = collect($welfareAfterCallback['approval-history'])
            ->where('Request_Id', 3)
            ->where('Decision', 'Admin Approved');
        $this->assertCount(1, $adminApprovalsAfter);
    }

    public function test_paid_billplz_redirect_verifies_via_api_even_when_x_signature_query_param_differs(): void
    {
        config(['services.billplz.x_signature_key' => 'sandbox-x-signature-key']);

        Http::fake([
            'https://www.billplz-sandbox.com/api/v3/bills' => Http::response([
                'id' => 'bpzwr1004',
                'collection_id' => 'testcol1',
                'paid' => false,
                'state' => 'due',
                'amount' => 18000,
                'url' => 'https://www.billplz-sandbox.com/bills/bpzwr1004',
            ], 200),
            'https://www.billplz-sandbox.com/api/v3/bills/bpzwr1004' => Http::response([
                'id' => 'bpzwr1004',
                'collection_id' => 'testcol1',
                'paid' => true,
                'state' => 'paid',
                'amount' => 18000,
                'name' => 'Sister Grace (Orphanage Admin)',
                'reference_1' => 'WR-2026-003',
                'reference_2' => '3',
                'paid_at' => '2026-12-07 10:50:00',
            ], 200),
        ]);

        $this->postJson(route('billplz.welfare.create'), [
            'request_id' => 3,
            'ticket_id' => 'WR-2026-003',
            'amount' => 180.00,
            'title' => 'Welfare Supply Request: Baju Sekolah',
        ])->assertOk();

        $redirectRes = $this->get('/payments/billplz/welfare/redirect?billplz[id]=bpzwr1004&billplz[paid]=true&billplz[x_signature]=mismatch');
        $redirectRes->assertRedirect(route('welfare-requests'));
        $redirectRes->assertSessionHas('welfare_payment_status.paid', true);
        $redirectRes->assertSessionHas('welfare_payment_status.receipt_ref', 'BPZ-WR-BPZWR1004');

        $welfare = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY);
        $req3 = collect($welfare['welfare-request'])->firstWhere('Request_Id', 3);
        $this->assertSame('Approved', $req3['Status']);
    }
}
