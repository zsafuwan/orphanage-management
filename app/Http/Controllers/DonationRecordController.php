<?php

namespace App\Http\Controllers;

use App\Services\DonationRecords;
use App\Services\LocalBackupStore;
use Illuminate\Http\Request;

class DonationRecordController extends Controller
{
    public function snapshot(DonationRecords $records)
    {
        return response()->json($records->snapshot())->header('Cache-Control', 'no-store');
    }

    public function registerDonor(Request $request, DonationRecords $records)
    {
        $data = $request->validate([
            'Donor_name' => 'required|string|max:100',
            'Contact_number' => 'nullable|string|max:100',
            'Email' => 'nullable|string|max:100',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $donorId = $records->findOrCreateDonor(
                    $data['Donor_name'],
                    $data['Contact_number'] ?? null,
                    isset($data['Email']) && filter_var($data['Email'], FILTER_VALIDATE_EMAIL) ? $data['Email'] : ($data['Email'] ?? null)
                );
                $row = $records->db()->table('donor')->where('Donor_Id', $donorId)->first();
                $records->snapshot();

                return response()->json(['record' => $row]);
            });
        } catch (\Throwable $e) {
            $defaults = DonationRecords::defaultSnapshot();
            $row = LocalBackupStore::upsert(DonationRecords::BACKUP_KEY, 'donor', 'Donor_Id', [
                'Donor_name' => mb_substr(trim($data['Donor_name']), 0, 100),
                'Contact_number' => $data['Contact_number'] ?? null,
                'Email' => $data['Email'] ?? null,
            ], null, $defaults);

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    public function recordContribution(Request $request, DonationRecords $records)
    {
        $data = $request->validate([
            'Donor_Id' => 'nullable|integer|min:1',
            'Donor_name' => 'nullable|string|max:100',
            'Contact_number' => 'nullable|string|max:100',
            'Email' => 'nullable|string|max:100',
            'Donation_Date' => 'nullable|date_format:Y-m-d',
            'Donation_Type' => 'required|string|max:50',
            'Amount' => 'nullable|numeric|min:0',
            'Item_name' => 'nullable|string|max:100',
            'Quantity' => 'nullable|integer|min:1',
            'Orphanage_Id' => 'nullable|integer|min:1',
            'Receipt_reference' => 'nullable|string|max:50',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $conn = $records->db();
                $date = $data['Donation_Date'] ?? now()->toDateString();

                if (! empty($data['Donor_Id']) && $conn->table('donor')->where('Donor_Id', $data['Donor_Id'])->exists()) {
                    $donorId = (int) $data['Donor_Id'];
                } else {
                    $donorId = $records->findOrCreateDonor(
                        $data['Donor_name'] ?? 'Anonymous Community Donor',
                        $data['Contact_number'] ?? null,
                        $data['Email'] ?? null
                    );
                }

                $donationId = (int) $conn->table('donation')->insertGetId([
                    'Donation_Date' => $date,
                    'Donation_Type' => mb_substr(trim($data['Donation_Type']), 0, 50),
                    'Amount' => isset($data['Amount']) ? round((float) $data['Amount'], 2) : 0.00,
                    'Donor_Id' => $donorId,
                ], 'Donation_Id');

                $receiptRef = $records->nextReceiptReference($data['Receipt_reference'] ?? null);
                $receiptId = (int) $conn->table('donation_receipt')->insertGetId([
                    'Receipt_date' => $date,
                    'Receipt_reference' => $receiptRef,
                    'Donation_Id' => $donationId,
                ], 'Receipt_id');

                $itemName = ! empty($data['Item_name'])
                    ? mb_substr(trim($data['Item_name']), 0, 100)
                    : 'General Orphanage Welfare Fund';
                $quantity = ! empty($data['Quantity']) ? (int) $data['Quantity'] : 1;

                $itemId = (int) $conn->table('donation_item')->insertGetId([
                    'Item_name' => $itemName,
                    'Quantity' => $quantity,
                    'Donation_id' => $donationId,
                ], 'Donation_Item_Id');

                $allocationId = (int) $conn->table('donation_allocation')->insertGetId([
                    'Donation_Item_Id' => $itemId,
                    'Orphanage_Id' => ! empty($data['Orphanage_Id']) ? (int) $data['Orphanage_Id'] : 1,
                    'Allocation_date' => $date,
                    'Quantity_Allocated' => $quantity,
                ], 'Allocation_Id');

                $records->snapshot();

                return response()->json([
                    'saved' => true,
                    'donor' => $conn->table('donor')->where('Donor_Id', $donorId)->first(),
                    'donation' => $conn->table('donation')->where('Donation_Id', $donationId)->first(),
                    'receipt' => $conn->table('donation_receipt')->where('Receipt_id', $receiptId)->first(),
                    'item' => $conn->table('donation_item')->where('Donation_Item_Id', $itemId)->first(),
                    'allocation' => $conn->table('donation_allocation')->where('Allocation_Id', $allocationId)->first(),
                ]);
            });
        } catch (\Throwable $e) {
            $defaults = DonationRecords::defaultSnapshot();
            $key = DonationRecords::BACKUP_KEY;
            $date = $data['Donation_Date'] ?? now()->toDateString();
            $donor = LocalBackupStore::findOrCreateBy($key, 'donor', 'Donor_Id', 'Donor_name', $data['Donor_name'] ?? 'Anonymous Community Donor', [
                'Donor_name' => mb_substr(trim($data['Donor_name'] ?? 'Anonymous Community Donor'), 0, 100),
                'Contact_number' => $data['Contact_number'] ?? null,
                'Email' => $data['Email'] ?? null,
            ], $defaults);
            $donorId = (int) ($donor['Donor_Id'] ?? 1);
            $donation = LocalBackupStore::upsert($key, 'donation', 'Donation_Id', [
                'Donation_Date' => $date,
                'Donation_Type' => mb_substr(trim($data['Donation_Type']), 0, 50),
                'Amount' => isset($data['Amount']) ? round((float) $data['Amount'], 2) : 0.00,
                'Donor_Id' => $donorId,
            ], null, $defaults);
            $donationId = (int) ($donation['Donation_Id'] ?? 1);
            $receipt = LocalBackupStore::upsert($key, 'donation-receipt', 'Receipt_id', [
                'Receipt_date' => $date,
                'Receipt_reference' => $data['Receipt_reference'] ?? ('RCP-'.date('Y').'-'.rand(1000, 9999)),
                'Donation_Id' => $donationId,
            ], null, $defaults);
            $quantity = ! empty($data['Quantity']) ? (int) $data['Quantity'] : 1;
            $item = LocalBackupStore::upsert($key, 'donation-item', 'Donation_Item_Id', [
                'Item_name' => mb_substr(trim($data['Item_name'] ?? 'General Orphanage Welfare Fund'), 0, 100),
                'Quantity' => $quantity,
                'Donation_id' => $donationId,
            ], null, $defaults);
            $allocation = LocalBackupStore::upsert($key, 'donation-allocation', 'Allocation_Id', [
                'Donation_Item_Id' => (int) ($item['Donation_Item_Id'] ?? 1),
                'Orphanage_Id' => ! empty($data['Orphanage_Id']) ? (int) $data['Orphanage_Id'] : 1,
                'Allocation_date' => $date,
                'Quantity_Allocated' => $quantity,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'donor' => $donor,
                'donation' => $donation,
                'receipt' => $receipt,
                'item' => $item,
                'allocation' => $allocation,
                'backup_failover' => true,
            ]);
        }
    }

    public function save(Request $request, string $resource, DonationRecords $records)
    {
        [$table, $key] = $records->definition($resource);
        $data = $request->validate($records->rules($resource));
        $id = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;

        $row = $records->db()->transaction(function () use ($records, $table, $key, $data, $id) {
            $conn = $records->db();
            if ($key && $id) {
                abort_unless($conn->table($table)->where($key, $id)->exists(), 404);
                $conn->table($table)->where($key, $id)->update($data);
            } else {
                $id = $conn->table($table)->insertGetId($data, $key);
            }

            return $conn->table($table)->where($key, $id)->first();
        });

        return response()->json(['record' => $row]);
    }
}
