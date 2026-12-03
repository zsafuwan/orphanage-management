<?php

namespace App\Http\Controllers;

use App\Services\BillplzService;
use App\Services\DonationRecords;
use App\Services\LocalBackupStore;
use Illuminate\Http\Request;

class BillplzPaymentController extends Controller
{
    public function showDonateForm(BillplzService $billplz)
    {
        return view('donate', [
            'isSandbox' => $billplz->isSandbox(),
            'isConfigured' => $billplz->isConfigured(),
        ]);
    }

    public function createBill(Request $request, BillplzService $billplz)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:100',
            'mobile' => 'nullable|string|max:20',
            'amount' => 'required|numeric|min:1|max:100000',
            'fund' => 'required|string|max:100',
            'orphanage_id' => 'nullable|integer|min:1',
        ]);

        if (! $billplz->isConfigured()) {
            return redirect()->route('donate')
                ->withInput()
                ->with('billplz_error', 'Billplz Sandbox API credentials are missing. Add BILLPLZ_API_KEY and BILLPLZ_COLLECTION_ID in .env to enable live checkout.');
        }

        $amountSen = (int) round((float) $data['amount'] * 100);
        if ($amountSen < 100) {
            return redirect()->route('donate')
                ->withInput()
                ->with('billplz_error', 'Minimum online donation is RM 1.00.');
        }

        $callbackUrl = config('services.billplz.callback_url') ?: route('billplz.callback');
        $redirectUrl = config('services.billplz.redirect_url') ?: route('billplz.redirect');
        $fund = trim((string) $data['fund']);
        $orphanageId = ! empty($data['orphanage_id']) ? (int) $data['orphanage_id'] : 1;

        try {
            $bill = $billplz->createBill([
                'name' => $data['name'],
                'email' => $data['email'],
                'mobile' => $data['mobile'] ?? null,
                'amount' => $amountSen,
                'callback_url' => $callbackUrl,
                'redirect_url' => $redirectUrl,
                'description' => "Donation for {$fund}",
                'fund' => $fund,
                'orphanage_id' => $orphanageId,
            ]);

            LocalBackupStore::upsert('billplz_transactions', 'bills', null, [
                'Bill_Id' => (string) ($bill['id'] ?? ''),
                'Donor_name' => mb_substr(trim((string) $data['name']), 0, 100),
                'Email' => mb_substr(trim((string) $data['email']), 0, 100),
                'Mobile' => ! empty($data['mobile']) ? mb_substr(trim((string) $data['mobile']), 0, 20) : null,
                'Amount_RM' => round($amountSen / 100, 2),
                'Fund' => $fund,
                'Orphanage_Id' => $orphanageId,
                'Status' => 'Pending',
                'Sandbox' => $billplz->isSandbox(),
                'Bill_Url' => (string) ($bill['url'] ?? ''),
                'Created_At' => now()->toDateTimeString(),
            ]);

            return redirect()->away((string) $bill['url']);
        } catch (\Throwable $e) {
            return redirect()->route('donate')
                ->withInput()
                ->with('billplz_error', 'Could not create Billplz payment bill: '.$e->getMessage());
        }
    }

    public function callback(Request $request, BillplzService $billplz, DonationRecords $records)
    {
        $payload = $request->all();

        if ($request->has('x_signature') && $billplz->xSignatureKey() !== '' && ! $billplz->verifyCallbackSignature($payload)) {
            return response('Invalid signature', 403);
        }

        $billId = trim((string) ($payload['id'] ?? ''));

        if ($billId !== '') {
            try {
                $bill = $billplz->getBill($billId);
                if (($bill['collection_id'] ?? '') === $billplz->collectionId() && ! empty($bill['paid'])) {
                    $this->recordPaidBillOnce($bill, $records);
                }
            } catch (\Throwable $e) {
                $isPaid = filter_var($payload['paid'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($isPaid) {
                    $this->recordPaidBillOnce([
                        'id' => $billId,
                        'paid' => true,
                        'amount' => (int) ($payload['amount'] ?? 0),
                        'name' => (string) ($payload['name'] ?? 'Online Donor'),
                        'email' => $payload['email'] ?? null,
                        'mobile' => $payload['mobile'] ?? null,
                        'reference_1' => $payload['reference_1'] ?? 'General Orphanage Welfare Fund',
                        'reference_2' => $payload['reference_2'] ?? 1,
                        'paid_at' => $payload['paid_at'] ?? now()->toDateTimeString(),
                    ], $records);
                }
            }
        }

        return response('OK', 200);
    }

    public function redirect(Request $request, BillplzService $billplz, DonationRecords $records)
    {
        $billplzParams = (array) $request->query('billplz', []);
        $billId = trim((string) ($billplzParams['id'] ?? $request->query('id', '')));

        if ($billId === '') {
            return view('donate-status', [
                'paid' => false,
                'bill' => null,
                'receiptRef' => null,
                'amountRm' => 0.0,
                'isSandbox' => $billplz->isSandbox(),
                'error' => 'Missing Billplz payment reference in redirect URL.',
            ]);
        }

        try {
            $bill = $billplz->getBill($billId);
            if (($bill['collection_id'] ?? '') !== $billplz->collectionId()) {
                return view('donate-status', [
                    'paid' => false,
                    'bill' => null,
                    'receiptRef' => null,
                    'amountRm' => 0.0,
                    'isSandbox' => $billplz->isSandbox(),
                    'error' => 'Billplz collection mismatch.',
                ]);
            }

            $isPaid = ! empty($bill['paid']);
            $amountRm = round(((int) ($bill['amount'] ?? 0)) / 100, 2);
            $receiptRef = null;

            if ($isPaid) {
                $receiptRef = $this->recordPaidBillOnce($bill, $records);
            }

            return view('donate-status', [
                'paid' => $isPaid,
                'bill' => $bill,
                'receiptRef' => $receiptRef,
                'amountRm' => $amountRm,
                'isSandbox' => $billplz->isSandbox(),
                'error' => null,
            ]);
        } catch (\Throwable $e) {
            return view('donate-status', [
                'paid' => false,
                'bill' => null,
                'receiptRef' => null,
                'amountRm' => 0.0,
                'isSandbox' => $billplz->isSandbox(),
                'error' => 'Unable to verify Billplz payment status: '.$e->getMessage(),
            ]);
        }
    }

    private function recordPaidBillOnce(array $bill, DonationRecords $records): string
    {
        $rawBillId = (string) ($bill['id'] ?? '');
        $billId = preg_replace('/[^A-Za-z0-9]/', '', $rawBillId);
        $receiptRef = mb_substr('BPZ-'.strtoupper($billId !== '' ? $billId : uniqid()), 0, 50);

        $donorName = mb_substr(trim((string) ($bill['name'] ?? 'Online Donor')) ?: 'Online Donor', 0, 100);
        $email = ! empty($bill['email']) ? mb_substr(trim((string) $bill['email']), 0, 100) : null;
        $mobile = ! empty($bill['mobile']) ? mb_substr(trim((string) $bill['mobile']), 0, 20) : null;
        $amountRm = round(max(0, (int) ($bill['amount'] ?? 0)) / 100, 2);
        $fundName = mb_substr(trim((string) ($bill['reference_1'] ?? '')) ?: 'General Orphanage Welfare Fund', 0, 100);
        $orphanageId = max(1, (int) ($bill['reference_2'] ?? 1));
        $date = ! empty($bill['paid_at']) ? date('Y-m-d', strtotime((string) $bill['paid_at'])) : now()->toDateString();

        $txSnapshot = LocalBackupStore::read('billplz_transactions', ['bills' => []]);
        $txBills = $txSnapshot['bills'] ?? [];
        $updatedExisting = false;
        foreach ($txBills as $idx => $existingTx) {
            if (($existingTx['Bill_Id'] ?? '') === $rawBillId && $rawBillId !== '') {
                $txBills[$idx]['Status'] = 'Paid';
                $txBills[$idx]['Receipt_Reference'] = $receiptRef;
                $txBills[$idx]['Paid_At'] = now()->toDateTimeString();
                $updatedExisting = true;
                break;
            }
        }
        if ($updatedExisting) {
            $txSnapshot['bills'] = $txBills;
            LocalBackupStore::write('billplz_transactions', $txSnapshot);
        } else {
            LocalBackupStore::upsert('billplz_transactions', 'bills', null, [
                'Bill_Id' => $rawBillId,
                'Receipt_Reference' => $receiptRef,
                'Donor_name' => $donorName,
                'Email' => $email,
                'Amount_RM' => $amountRm,
                'Fund' => $fundName,
                'Status' => 'Paid',
                'Paid_At' => now()->toDateTimeString(),
            ]);
        }

        try {
            return $records->db()->transaction(function () use ($records, $receiptRef, $donorName, $email, $mobile, $amountRm, $fundName, $orphanageId, $date) {
                $conn = $records->db();

                if ($conn->table('donation_receipt')->where('Receipt_reference', $receiptRef)->exists()) {
                    return $receiptRef;
                }

                $donorId = $records->findOrCreateDonor($donorName, $mobile, $email);

                $donationId = (int) $conn->table('donation')->insertGetId([
                    'Donation_Date' => $date,
                    'Donation_Type' => 'Online (Billplz)',
                    'Amount' => $amountRm,
                    'Donor_Id' => $donorId,
                ], 'Donation_Id');

                $conn->table('donation_receipt')->insertGetId([
                    'Receipt_date' => $date,
                    'Receipt_reference' => $receiptRef,
                    'Donation_Id' => $donationId,
                ], 'Receipt_id');

                $itemId = (int) $conn->table('donation_item')->insertGetId([
                    'Item_name' => $fundName,
                    'Quantity' => 1,
                    'Donation_id' => $donationId,
                ], 'Donation_Item_Id');

                $conn->table('donation_allocation')->insertGetId([
                    'Donation_Item_Id' => $itemId,
                    'Orphanage_Id' => $orphanageId,
                    'Allocation_date' => $date,
                    'Quantity_Allocated' => 1,
                ], 'Allocation_Id');

                $records->snapshot();

                return $receiptRef;
            });
        } catch (\Throwable $e) {
            $defaults = DonationRecords::defaultSnapshot();
            $key = DonationRecords::BACKUP_KEY;
            $snapshot = LocalBackupStore::read($key, $defaults);

            foreach ($snapshot['donation-receipt'] ?? [] as $existingReceipt) {
                if (($existingReceipt['Receipt_reference'] ?? '') === $receiptRef) {
                    return $receiptRef;
                }
            }

            $donor = LocalBackupStore::findOrCreateBy($key, 'donor', 'Donor_Id', 'Donor_name', $donorName, [
                'Donor_name' => $donorName,
                'Contact_number' => $mobile,
                'Email' => $email,
            ], $defaults);
            $donorId = (int) ($donor['Donor_Id'] ?? 1);

            $donation = LocalBackupStore::upsert($key, 'donation', 'Donation_Id', [
                'Donation_Date' => $date,
                'Donation_Type' => 'Online (Billplz)',
                'Amount' => $amountRm,
                'Donor_Id' => $donorId,
            ], null, $defaults);
            $donationId = (int) ($donation['Donation_Id'] ?? 1);

            LocalBackupStore::upsert($key, 'donation-receipt', 'Receipt_id', [
                'Receipt_date' => $date,
                'Receipt_reference' => $receiptRef,
                'Donation_Id' => $donationId,
            ], null, $defaults);

            $item = LocalBackupStore::upsert($key, 'donation-item', 'Donation_Item_Id', [
                'Item_name' => $fundName,
                'Quantity' => 1,
                'Donation_id' => $donationId,
            ], null, $defaults);

            LocalBackupStore::upsert($key, 'donation-allocation', 'Allocation_Id', [
                'Donation_Item_Id' => (int) ($item['Donation_Item_Id'] ?? 1),
                'Orphanage_Id' => $orphanageId,
                'Allocation_date' => $date,
                'Quantity_Allocated' => 1,
            ], null, $defaults);

            return $receiptRef;
        }
    }
}
