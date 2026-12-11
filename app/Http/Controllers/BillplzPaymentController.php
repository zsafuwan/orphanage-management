<?php

namespace App\Http\Controllers;

use App\Services\BillplzService;
use App\Services\DonationRecords;
use App\Services\LocalBackupStore;
use App\Services\OrphanageDirectory;
use App\Services\WelfareRequestRecords;
use Illuminate\Http\Request;

class BillplzPaymentController extends Controller
{
    public function showDonateForm(BillplzService $billplz, OrphanageDirectory $orphanageDirectory)
    {
        $orphanages = $orphanageDirectory->allForSqlsrv();
        if (empty($orphanages)) {
            $orphanages = [
                ['Orphanage_Id' => 1, 'Name' => 'Rumah Anak Yatim Kasih'],
            ];
        }

        return view('donate', [
            'isSandbox' => $billplz->isSandbox(),
            'isConfigured' => $billplz->isConfigured(),
            'orphanages' => $orphanages,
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

    public function createWelfareBill(Request $request, BillplzService $billplz, WelfareRequestRecords $welfareRecords)
    {
        $data = $request->validate([
            'request_id' => 'required|integer|min:1',
            'ticket_id' => 'nullable|string|max:50',
            'amount' => 'required|numeric|min:1|max:100000',
            'title' => 'nullable|string|max:150',
            'beneficiary_name' => 'nullable|string|max:150',
            'approved_by' => 'nullable|string|max:100',
            'funding_source' => 'nullable|string|max:150',
            'remarks' => 'nullable|string|max:350',
            'email' => 'nullable|email|max:100',
        ]);

        if (! $billplz->isConfigured()) {
            $msg = 'Billplz Sandbox API credentials are missing. Add BILLPLZ_API_KEY and BILLPLZ_COLLECTION_ID in .env to enable payment checkout.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('welfare-requests')->with('welfare_payment_status', ['paid' => false, 'error' => $msg]);
        }

        $requestId = (int) $data['request_id'];
        $reqRow = $this->findWelfareRequestRow($welfareRecords, $requestId);
        $currentStatus = (string) ($reqRow['Status'] ?? '');

        if (! $reqRow || strcasecmp($currentStatus, 'Pending Admin') !== 0) {
            $msg = ($reqRow && preg_match('/^(approved|admin rejected|rejected|received)/i', $currentStatus))
                ? 'This welfare request has already been processed.'
                : 'Director approval is required before Admin can approve and pay this request.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('welfare-requests')->with('welfare_payment_status', ['paid' => false, 'error' => $msg]);
        }

        $amountSen = (int) round((float) $data['amount'] * 100);
        if ($amountSen < 100) {
            $msg = 'Minimum online payment is RM 1.00.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('welfare-requests')->with('welfare_payment_status', ['paid' => false, 'error' => $msg]);
        }

        $callbackUrl = route('billplz.welfare.callback');
        $redirectUrl = route('billplz.welfare.redirect');
        $ticketLabel = trim((string) ($data['ticket_id'] ?? '')) ?: ('WR-'.date('Y').'-'.str_pad((string) $requestId, 3, '0', STR_PAD_LEFT));
        $approvedBy = trim((string) ($data['approved_by'] ?? '')) ?: 'Sister Grace (Orphanage Admin)';
        $email = trim((string) ($data['email'] ?? '')) ?: 'admin@hopehaven.org.my';
        $fundingSource = trim((string) ($data['funding_source'] ?? '')) ?: 'General Orphanage Welfare Allocation';
        $remarks = trim((string) ($data['remarks'] ?? '')) ?: 'Approved by Admin and paid via Billplz payment gateway.';
        $title = trim((string) ($data['title'] ?? '')) ?: "Welfare Request #{$requestId}";
        $beneficiaryName = trim((string) ($data['beneficiary_name'] ?? '')) ?: 'Resident Beneficiary';
        $orphanageId = (int) ($reqRow['Orphanage_Id'] ?? 1);

        try {
            $bill = $billplz->createBill([
                'name' => $approvedBy,
                'email' => $email,
                'amount' => $amountSen,
                'callback_url' => $callbackUrl,
                'redirect_url' => $redirectUrl,
                'description' => mb_substr("Welfare Approval {$ticketLabel}: {$title}", 0, 200),
                'reference_1_label' => 'Welfare Request',
                'reference_1' => $ticketLabel,
                'reference_2_label' => 'Request_Id',
                'reference_2' => (string) $requestId,
            ]);

            $amountRm = round($amountSen / 100, 2);

            LocalBackupStore::upsert('billplz_welfare_transactions', 'bills', null, [
                'Bill_Id' => (string) ($bill['id'] ?? ''),
                'Request_Id' => $requestId,
                'Ticket_Id' => $ticketLabel,
                'Title' => mb_substr($title, 0, 150),
                'Beneficiary_Name' => mb_substr($beneficiaryName, 0, 150),
                'Orphanage_Id' => $orphanageId,
                'Amount_RM' => $amountRm,
                'Approved_By' => mb_substr($approvedBy, 0, 100),
                'Funding_Source' => mb_substr($fundingSource, 0, 150),
                'Remarks' => mb_substr($remarks, 0, 350),
                'Status' => 'Pending',
                'Approval_Finalized' => false,
                'Sandbox' => $billplz->isSandbox(),
                'Bill_Url' => (string) ($bill['url'] ?? ''),
                'Created_At' => now()->toDateTimeString(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'bill_id' => (string) $bill['id'],
                    'bill_url' => (string) $bill['url'],
                    'amount_rm' => $amountRm,
                    'ticket_id' => $ticketLabel,
                ]);
            }

            return redirect()->away((string) $bill['url']);
        } catch (\Throwable $e) {
            $msg = 'Could not create Billplz payment bill: '.$e->getMessage();

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('welfare-requests')->with('welfare_payment_status', ['paid' => false, 'error' => $msg]);
        }
    }

    public function welfareCallback(Request $request, BillplzService $billplz, WelfareRequestRecords $welfareRecords)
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
                    $this->finalizePaidWelfareBillOnce($bill, $welfareRecords);
                }
            } catch (\Throwable $e) {
                if (filter_var($payload['paid'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $this->finalizePaidWelfareBillOnce([
                        'id' => $billId,
                        'paid' => true,
                        'amount' => (int) ($payload['amount'] ?? 0),
                        'name' => (string) ($payload['name'] ?? 'Sister Grace (Orphanage Admin)'),
                        'reference_1' => $payload['reference_1'] ?? null,
                        'reference_2' => $payload['reference_2'] ?? null,
                        'paid_at' => $payload['paid_at'] ?? now()->toDateTimeString(),
                    ], $welfareRecords);
                }
            }
        }

        return response('OK', 200);
    }

    public function welfareRedirect(Request $request, BillplzService $billplz, WelfareRequestRecords $welfareRecords)
    {
        $billplzParams = (array) $request->query('billplz', []);
        $billId = trim((string) ($billplzParams['id'] ?? $request->query('id', '')));

        if ($billId === '') {
            return redirect()->route('welfare-requests')->with('welfare_payment_status', [
                'paid' => false,
                'is_sandbox' => $billplz->isSandbox(),
                'error' => 'Missing Billplz payment reference in redirect URL.',
            ]);
        }

        try {
            $bill = $billplz->getBill($billId);
            if (($bill['collection_id'] ?? '') !== $billplz->collectionId()) {
                return redirect()->route('welfare-requests')->with('welfare_payment_status', [
                    'paid' => false,
                    'bill_id' => $billId,
                    'is_sandbox' => $billplz->isSandbox(),
                    'error' => 'Billplz collection mismatch.',
                ]);
            }

            if (! empty($bill['paid'])) {
                $result = $this->finalizePaidWelfareBillOnce($bill, $welfareRecords);

                return redirect()->route('welfare-requests')->with('welfare_payment_status', [
                    'paid' => true,
                    'ticket_id' => $result['ticket_id'],
                    'request_id' => $result['request_id'],
                    'title' => $result['title'],
                    'amount_rm' => $result['amount_rm'],
                    'receipt_ref' => $result['receipt_ref'],
                    'bill_id' => (string) ($bill['id'] ?? $billId),
                    'is_sandbox' => $billplz->isSandbox(),
                ]);
            }

            $tx = $this->updateWelfareTransactionStatus((string) ($bill['id'] ?? $billId), 'Unpaid');
            $amountRm = round(((int) ($bill['amount'] ?? 0)) / 100, 2);

            return redirect()->route('welfare-requests')->with('welfare_payment_status', [
                'paid' => false,
                'ticket_id' => $tx['Ticket_Id'] ?? ($bill['reference_1'] ?? null),
                'request_id' => (int) ($tx['Request_Id'] ?? $bill['reference_2'] ?? 0),
                'amount_rm' => $amountRm,
                'bill_id' => (string) ($bill['id'] ?? $billId),
                'is_sandbox' => $billplz->isSandbox(),
                'error' => 'Payment was cancelled or not completed on Billplz. The welfare request remains pending Admin approval.',
            ]);
        } catch (\Throwable $e) {
            return redirect()->route('welfare-requests')->with('welfare_payment_status', [
                'paid' => false,
                'bill_id' => $billId,
                'is_sandbox' => $billplz->isSandbox(),
                'error' => 'Unable to verify Billplz payment status: '.$e->getMessage(),
            ]);
        }
    }

    private function findWelfareRequestRow(WelfareRequestRecords $welfareRecords, int $requestId): ?array
    {
        try {
            $rows = $welfareRecords->query(
                'SELECT * FROM dbo.Welfare_Request WHERE Request_Id = @Request_Id',
                ['Request_Id' => $requestId]
            );
            if (! empty($rows)) {
                return (array) $rows[0];
            }
        } catch (\Throwable $e) {
            // Fall through to local backup snapshot
        }

        $snapshot = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY, WelfareRequestRecords::defaultSnapshot());
        foreach ($snapshot['welfare-request'] ?? [] as $row) {
            if ((int) ($row['Request_Id'] ?? 0) === $requestId) {
                return (array) $row;
            }
        }

        return null;
    }

    private function updateWelfareTransactionStatus(string $billId, string $status, array $extra = []): ?array
    {
        if ($billId === '') {
            return null;
        }

        $txSnapshot = LocalBackupStore::read('billplz_welfare_transactions', ['bills' => []]);
        $txBills = $txSnapshot['bills'] ?? [];
        $matched = null;

        foreach ($txBills as $idx => $existingTx) {
            if (($existingTx['Bill_Id'] ?? '') === $billId) {
                $txBills[$idx] = array_merge($existingTx, ['Status' => $status], $extra);
                $matched = $txBills[$idx];
                break;
            }
        }

        if ($matched !== null) {
            $txSnapshot['bills'] = $txBills;
            LocalBackupStore::write('billplz_welfare_transactions', $txSnapshot);
        }

        return $matched;
    }

    private function finalizePaidWelfareBillOnce(array $bill, WelfareRequestRecords $welfareRecords): array
    {
        $rawBillId = (string) ($bill['id'] ?? '');
        $cleanBillId = preg_replace('/[^A-Za-z0-9]/', '', $rawBillId);
        $receiptRef = mb_substr('BPZ-WR-'.strtoupper($cleanBillId !== '' ? $cleanBillId : uniqid()), 0, 50);

        $txSnapshot = LocalBackupStore::read('billplz_welfare_transactions', ['bills' => []]);
        $txBills = $txSnapshot['bills'] ?? [];
        $txIndex = null;
        $tx = null;

        foreach ($txBills as $idx => $existingTx) {
            if ($rawBillId !== '' && ($existingTx['Bill_Id'] ?? '') === $rawBillId) {
                $txIndex = $idx;
                $tx = $existingTx;
                break;
            }
        }

        $requestId = (int) ($tx['Request_Id'] ?? $bill['reference_2'] ?? 0);
        $ticketId = (string) ($tx['Ticket_Id'] ?? $bill['reference_1'] ?? ($requestId > 0 ? 'WR-'.date('Y').'-'.str_pad((string) $requestId, 3, '0', STR_PAD_LEFT) : ''));
        $title = (string) ($tx['Title'] ?? "Welfare Request #{$requestId}");
        $approvedBy = (string) ($tx['Approved_By'] ?? $bill['name'] ?? 'Sister Grace (Orphanage Admin)');
        $fundingSource = (string) ($tx['Funding_Source'] ?? 'General Orphanage Welfare Allocation');
        $remarks = (string) ($tx['Remarks'] ?? 'Approved by Admin and paid via Billplz payment gateway.');
        $amountRm = isset($tx['Amount_RM'])
            ? round((float) $tx['Amount_RM'], 2)
            : round(max(0, (int) ($bill['amount'] ?? 0)) / 100, 2);

        if ($tx && ! empty($tx['Approval_Finalized'])) {
            return [
                'request_id' => $requestId,
                'ticket_id' => $ticketId,
                'title' => $title,
                'amount_rm' => $amountRm,
                'receipt_ref' => (string) ($tx['Receipt_Reference'] ?? $receiptRef),
            ];
        }

        if ($requestId > 0) {
            $now = now()->format('Y-m-d H:i:s');
            $notifMsg = mb_substr(
                "WR #{$requestId} Admin Approved by {$approvedBy} | Fund: {$fundingSource} | Remarks: {$remarks} (Billplz Paid: RM ".number_format($amountRm, 2).", Ref: {$receiptRef})",
                0,
                500
            );

            try {
                $existingRows = $welfareRecords->query(
                    'SELECT Status FROM dbo.Welfare_Request WHERE Request_Id = @Request_Id',
                    ['Request_Id' => $requestId]
                );
                $currentStatus = (string) ($existingRows[0]['Status'] ?? '');

                if (strcasecmp($currentStatus, 'Approved') !== 0) {
                    $reviewerUser = $welfareRecords->findOrCreateUser($approvedBy, 'Admin');
                    $reviewerUserId = (int) $reviewerUser['User_Id'];

                    $welfareRecords->statement(
                        'UPDATE dbo.Welfare_Request SET Status = @Status WHERE Request_Id = @Request_Id',
                        ['Status' => 'Approved', 'Request_Id' => $requestId]
                    );
                    $welfareRecords->statement(
                        'UPDATE dbo.Request_Item SET Quantity_Approved = Quantity_Requested, Quantity_Fulfilled = Quantity_Requested WHERE Request_Id = @Request_Id',
                        ['Request_Id' => $requestId]
                    );
                    $welfareRecords->query(
                        'INSERT INTO dbo.Approval_History (Decision, Decision_Date, User_Id, Request_Id) OUTPUT INSERTED.* VALUES (@Decision, @Decision_Date, @User_Id, @Request_Id)',
                        [
                            'Decision' => 'Admin Approved',
                            'Decision_Date' => $now,
                            'User_Id' => $reviewerUserId,
                            'Request_Id' => $requestId,
                        ]
                    );
                    $welfareRecords->createNotification($notifMsg, $reviewerUserId, 'Unread');
                    $welfareRecords->snapshot();
                }
            } catch (\Throwable $e) {
                $defaults = WelfareRequestRecords::defaultSnapshot();
                $key = WelfareRequestRecords::BACKUP_KEY;
                $snapshot = LocalBackupStore::read($key, $defaults);

                $currentStatus = '';
                foreach ($snapshot['welfare-request'] ?? [] as $reqRow) {
                    if ((int) ($reqRow['Request_Id'] ?? 0) === $requestId) {
                        $currentStatus = (string) ($reqRow['Status'] ?? '');
                        break;
                    }
                }

                if (strcasecmp($currentStatus, 'Approved') !== 0) {
                    $reviewerUser = LocalBackupStore::findOrCreateBy($key, 'user', 'User_Id', 'Username', $approvedBy, [
                        'Username' => mb_substr(trim($approvedBy), 0, 100),
                        'Role' => 'Admin',
                    ], $defaults);
                    $reviewerUserId = (int) ($reviewerUser['User_Id'] ?? 1);

                    LocalBackupStore::upsert($key, 'welfare-request', 'Request_Id', [
                        'Status' => 'Approved',
                    ], $requestId, $defaults);

                    $snapshot = LocalBackupStore::read($key, $defaults);
                    foreach ($snapshot['request-item'] ?? [] as $idx => $ri) {
                        if ((int) ($ri['Request_Id'] ?? 0) === $requestId) {
                            $qtyReq = (int) ($ri['Quantity_Requested'] ?? 1);
                            $snapshot['request-item'][$idx]['Quantity_Approved'] = $qtyReq;
                            $snapshot['request-item'][$idx]['Quantity_Fulfilled'] = $qtyReq;
                        }
                    }
                    LocalBackupStore::write($key, $snapshot);

                    LocalBackupStore::upsert($key, 'approval-history', 'Approval_Id', [
                        'Decision' => 'Admin Approved',
                        'Decision_Date' => $now,
                        'User_Id' => $reviewerUserId,
                        'Request_Id' => $requestId,
                    ], null, $defaults);

                    LocalBackupStore::upsert($key, 'notification', 'Notification_Id', [
                        'Message' => $notifMsg,
                        'Status' => 'Unread',
                        'User_Id' => $reviewerUserId,
                    ], null, $defaults);
                }
            }
        }

        if ($txIndex !== null) {
            $txBills[$txIndex]['Status'] = 'Paid';
            $txBills[$txIndex]['Receipt_Reference'] = $receiptRef;
            $txBills[$txIndex]['Paid_At'] = now()->toDateTimeString();
            $txBills[$txIndex]['Approval_Finalized'] = true;
            $txSnapshot['bills'] = $txBills;
            LocalBackupStore::write('billplz_welfare_transactions', $txSnapshot);
        } else {
            LocalBackupStore::upsert('billplz_welfare_transactions', 'bills', null, [
                'Bill_Id' => $rawBillId,
                'Request_Id' => $requestId,
                'Ticket_Id' => $ticketId,
                'Title' => mb_substr($title, 0, 150),
                'Amount_RM' => $amountRm,
                'Approved_By' => mb_substr($approvedBy, 0, 100),
                'Funding_Source' => mb_substr($fundingSource, 0, 150),
                'Remarks' => mb_substr($remarks, 0, 350),
                'Status' => 'Paid',
                'Receipt_Reference' => $receiptRef,
                'Paid_At' => now()->toDateTimeString(),
                'Approval_Finalized' => true,
            ]);
        }

        return [
            'request_id' => $requestId,
            'ticket_id' => $ticketId,
            'title' => $title,
            'amount_rm' => $amountRm,
            'receipt_ref' => $receiptRef,
        ];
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
