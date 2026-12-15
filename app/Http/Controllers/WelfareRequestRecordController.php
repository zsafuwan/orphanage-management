<?php

namespace App\Http\Controllers;

use App\Services\LocalBackupStore;
use App\Services\WelfareRequestRecords;
use Illuminate\Http\Request;

class WelfareRequestRecordController extends Controller
{
    public function snapshot(WelfareRequestRecords $records)
    {
        return response()->json($records->snapshot())->header('Cache-Control', 'no-store');
    }

    public function submitRequest(Request $request, WelfareRequestRecords $records)
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'category' => 'nullable|string|max:100',
            'beneficiary_name' => 'nullable|string|max:150',
            'beneficiary_id' => 'nullable|string|max:50',
            'dorm' => 'nullable|string|max:150',
            'urgency' => 'nullable|string|max:50',
            'cost' => 'nullable|numeric|min:0',
            'justification' => 'nullable|string|max:400',
            'requested_by' => 'nullable|string|max:100',
            'line_items' => 'nullable|array',
            'line_items.*.item' => 'required_with:line_items|string|max:150',
            'line_items.*.qty' => 'nullable|integer|min:1',
            'line_items.*.cost' => 'nullable|numeric|min:0',
        ]);

        $requestedBy = $data['requested_by'] ?? 'Nurse Mary (Active Caregiver)';
        $dormName = $data['dorm'] ?? 'Rumah Anak Yatim Kasih';
        $now = now()->format('Y-m-d H:i:s');
        $lineItems = $data['line_items'] ?? [];
        if (empty($lineItems)) {
            $lineItems = [
                [
                    'item' => $data['title'],
                    'qty' => max(1, (int) round((float) ($data['cost'] ?? 1))),
                    'cost' => (float) ($data['cost'] ?? 1),
                ],
            ];
        }
        $beneficiary = $data['beneficiary_name'] ?? 'Resident Child';
        $category = $data['category'] ?? 'Medical / Surgical';
        $urgency = $data['urgency'] ?? 'High';
        $justification = $data['justification'] ?? 'Submitted by caregiver on duty.';

        $masterHome = app(\App\Services\OrphanageDirectory::class)->findOrCreate($dormName);

        try {
            $authUserId = auth()->check() ? (int) auth()->id() : 0;
            if ($authUserId > 0) {
                $userId = $authUserId;
            } else {
                $user = $records->findOrCreateUser($requestedBy, 'Staff');
                $userId = (int) $user['User_Id'];
            }

            $orphanageId = (int) ($masterHome['Orphanage_Id'] ?? 1);

            $reqRows = $records->query(
                'INSERT INTO dbo.Welfare_Request (Request_Date, Status, Orphanage_Id, User_Id) OUTPUT INSERTED.* VALUES (@Request_Date, @Status, @Orphanage_Id, @User_Id)',
                [
                    'Request_Date' => $now,
                    'Status' => 'Pending Director',
                    'Orphanage_Id' => $orphanageId,
                    'User_Id' => $userId,
                ]
            );
            $welfareRequest = $reqRows[0];
            $requestId = (int) $welfareRequest['Request_Id'];

            $createdItems = [];
            foreach ($lineItems as $li) {
                $itemName = trim($li['item']);
                $qtyReq = isset($li['qty']) ? max(1, (int) $li['qty']) : max(1, (int) round((float) ($li['cost'] ?? 1)));
                $invItem = $records->findOrCreateInventoryItem($itemName, $orphanageId, max(20, $qtyReq), 5);
                $itemId = (int) $invItem['Item_Id'];

                $riRows = $records->query(
                    'INSERT INTO dbo.Request_Item (Request_Id, Item_Id, Quantity_Requested, Quantity_Approved, Quantity_Fulfilled) OUTPUT INSERTED.* VALUES (@Request_Id, @Item_Id, @Quantity_Requested, 0, 0)',
                    [
                        'Request_Id' => $requestId,
                        'Item_Id' => $itemId,
                        'Quantity_Requested' => $qtyReq,
                    ]
                );
                if (! empty($riRows)) {
                    $createdItems[] = $riRows[0];
                }
            }

            $notifMsg = "WR #{$requestId}: {$data['title']} | Child: {$beneficiary} | Cat: {$category} | Urgency: {$urgency} | Note: {$justification}";
            $notification = $records->createNotification($notifMsg, $userId, 'Unread');
            $records->snapshot();

            return response()->json([
                'saved' => true,
                'request' => $welfareRequest,
                'request_items' => $createdItems,
                'notification' => $notification,
            ]);
        } catch (\Throwable $e) {
            $defaults = WelfareRequestRecords::defaultSnapshot();
            $key = WelfareRequestRecords::BACKUP_KEY;

            $authUserId = auth()->check() ? (int) auth()->id() : 0;
            if ($authUserId > 0) {
                $userId = $authUserId;
            } else {
                $user = LocalBackupStore::findOrCreateBy($key, 'user', 'User_Id', 'Username', $requestedBy, [
                    'Username' => mb_substr(trim($requestedBy), 0, 100),
                    'Role' => 'Staff',
                ], $defaults);
                $userId = (int) ($user['User_Id'] ?? 2);
            }

            $orphanageId = (int) ($masterHome['Orphanage_Id'] ?? 1);

            $welfareRequest = LocalBackupStore::upsert($key, 'welfare-request', 'Request_Id', [
                'Request_Date' => $now,
                'Status' => 'Pending Director',
                'Orphanage_Id' => $orphanageId,
                'User_Id' => $userId,
            ], null, $defaults);
            $requestId = (int) $welfareRequest['Request_Id'];

            $createdItems = [];
            foreach ($lineItems as $li) {
                $itemName = trim($li['item']);
                $qtyReq = isset($li['qty']) ? max(1, (int) $li['qty']) : max(1, (int) round((float) ($li['cost'] ?? 1)));
                $invItem = LocalBackupStore::findOrCreateBy($key, 'inventory', 'Item_Id', 'Name', $itemName, [
                    'Name' => mb_substr($itemName, 0, 150),
                    'Quantity' => max(20, $qtyReq),
                    'Minimum_Stock' => 5,
                    'Orphanage_Id' => $orphanageId,
                    'Category_Id' => null,
                ], $defaults);
                $itemId = (int) ($invItem['Item_Id'] ?? 1);

                $createdItems[] = LocalBackupStore::upsert($key, 'request-item', 'Request_Item_Id', [
                    'Request_Id' => $requestId,
                    'Item_Id' => $itemId,
                    'Quantity_Requested' => $qtyReq,
                    'Quantity_Approved' => 0,
                    'Quantity_Fulfilled' => 0,
                ], null, $defaults);
            }

            $notifMsg = "WR #{$requestId}: {$data['title']} | Child: {$beneficiary} | Cat: {$category} | Urgency: {$urgency} | Note: {$justification}";
            $notification = LocalBackupStore::upsert($key, 'notification', 'Notification_Id', [
                'Message' => mb_substr($notifMsg, 0, 500),
                'Status' => 'Unread',
                'User_Id' => $userId,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'request' => $welfareRequest,
                'request_items' => $createdItems,
                'notification' => $notification,
                'backup_failover' => true,
            ]);
        }
    }

    public function decideRequest(Request $request, WelfareRequestRecords $records)
    {
        $data = $request->validate([
            'request_id' => 'required|integer|min:1',
            'decision' => 'required|string|max:50',
            'stage' => 'nullable|string|in:director,admin,director_inventory',
            'approved_by' => 'nullable|string|max:100',
            'funding_source' => 'nullable|string|max:150',
            'remarks' => 'nullable|string|max:350',
        ]);

        $requestId = (int) $data['request_id'];
        $stage = strtolower((string) ($data['stage'] ?? 'admin'));
        $isDirectorInventoryStage = $stage === 'director_inventory';
        $isDirectorStage = $stage === 'director' || $isDirectorInventoryStage;
        $isApproved = stripos($data['decision'], 'Reject') === false && stripos($data['decision'], 'Decline') === false && stripos($data['decision'], 'Return') === false;

        if ($isDirectorInventoryStage) {
            $status = $isApproved ? 'Director Approved' : 'Director Rejected';
            $decisionLabel = $isApproved ? 'Director Approved' : 'Director Rejected';
            $reviewerRole = 'Director';
            $reviewerName = $data['approved_by'] ?? 'Sister Sarah (Orphanage Director)';
            $funding = $data['funding_source'] ?? 'Central Storeroom Inventory Allocation';
            $remarks = $data['remarks'] ?? ($isApproved ? 'Approved by Director for inventory supply fulfillment.' : 'Returned during Director inventory review.');
            $notifMsg = "WR #{$requestId} {$decisionLabel} by {$reviewerName} | Remarks: {$remarks}";
        } elseif ($isDirectorStage) {
            $status = $isApproved ? 'Pending Admin' : 'Director Rejected';
            $decisionLabel = $isApproved ? 'Director Approved' : 'Director Rejected';
            $reviewerRole = 'Director';
            $reviewerName = $data['approved_by'] ?? 'Sister Sarah (Orphanage Director)';
            $funding = 'N/A';
            $remarks = $data['remarks'] ?? ($isApproved ? 'Approved by Director and forwarded to Admin.' : 'Rejected during Director review.');
            $notifMsg = "WR #{$requestId} {$decisionLabel} by {$reviewerName} | Remarks: {$remarks}";
        } else {
            $status = $isApproved ? 'Approved' : 'Admin Rejected';
            $decisionLabel = $isApproved ? 'Admin Approved' : 'Admin Rejected';
            $reviewerRole = 'Admin';
            $reviewerName = $data['approved_by'] ?? 'Sister Grace (Orphanage Admin)';
            $funding = $data['funding_source'] ?? 'Orphanage Welfare Fund';
            $remarks = $data['remarks'] ?? ($isApproved ? 'Approved by Admin for beneficiary welfare.' : 'Rejected after Admin review.');
            $notifMsg = "WR #{$requestId} {$decisionLabel} by {$reviewerName} | Fund: {$funding} | Remarks: {$remarks}";
        }

        $now = now()->format('Y-m-d H:i:s');

        try {
            $existingRows = $records->query('SELECT * FROM dbo.Welfare_Request WHERE Request_Id = @Request_Id', ['Request_Id' => $requestId]);
            $currentStatus = (string) ($existingRows[0]['Status'] ?? '');

            if (! $isDirectorStage && strcasecmp($currentStatus, 'Pending Admin') !== 0) {
                return response()->json([
                    'message' => 'Director approval is required before Admin can review this request.',
                ], 422);
            }

            if ($isDirectorStage && $currentStatus !== '' && ! preg_match('/^pending(\s+director)?$/i', $currentStatus)) {
                return response()->json([
                    'message' => 'This request has already completed Director review.',
                ], 422);
            }

            $reviewerUser = $records->findOrCreateUser($reviewerName, $reviewerRole);
            $reviewerUserId = (int) $reviewerUser['User_Id'];

            $records->statement(
                'UPDATE dbo.Welfare_Request SET Status = @Status WHERE Request_Id = @Request_Id',
                ['Status' => $status, 'Request_Id' => $requestId]
            );

            if (! $isDirectorStage) {
                if ($isApproved) {
                    $records->statement(
                        'UPDATE dbo.Request_Item SET Quantity_Approved = Quantity_Requested, Quantity_Fulfilled = Quantity_Requested WHERE Request_Id = @Request_Id',
                        ['Request_Id' => $requestId]
                    );
                } else {
                    $records->statement(
                        'UPDATE dbo.Request_Item SET Quantity_Approved = 0, Quantity_Fulfilled = 0 WHERE Request_Id = @Request_Id',
                        ['Request_Id' => $requestId]
                    );
                }
            } elseif ($isDirectorInventoryStage) {
                if ($isApproved) {
                    $records->statement(
                        'UPDATE dbo.Request_Item SET Quantity_Approved = Quantity_Requested WHERE Request_Id = @Request_Id',
                        ['Request_Id' => $requestId]
                    );
                } else {
                    $records->statement(
                        'UPDATE dbo.Request_Item SET Quantity_Approved = 0, Quantity_Fulfilled = 0 WHERE Request_Id = @Request_Id',
                        ['Request_Id' => $requestId]
                    );
                }
            }

            $approvalRows = $records->query(
                'INSERT INTO dbo.Approval_History (Decision, Decision_Date, User_Id, Request_Id) OUTPUT INSERTED.* VALUES (@Decision, @Decision_Date, @User_Id, @Request_Id)',
                [
                    'Decision' => $decisionLabel,
                    'Decision_Date' => $now,
                    'User_Id' => $reviewerUserId,
                    'Request_Id' => $requestId,
                ]
            );

            $notification = $records->createNotification($notifMsg, $reviewerUserId, 'Unread');
            $updatedReq = $records->query('SELECT * FROM dbo.Welfare_Request WHERE Request_Id = @Request_Id', ['Request_Id' => $requestId]);
            $records->snapshot();

            return response()->json([
                'saved' => true,
                'request' => $updatedReq[0] ?? null,
                'approval' => $approvalRows[0] ?? null,
                'notification' => $notification,
            ]);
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

            if (! $isDirectorStage && strcasecmp($currentStatus, 'Pending Admin') !== 0) {
                return response()->json([
                    'message' => 'Director approval is required before Admin can review this request.',
                ], 422);
            }

            if ($isDirectorStage && $currentStatus !== '' && ! preg_match('/^pending(\s+director)?$/i', $currentStatus)) {
                return response()->json([
                    'message' => 'This request has already completed Director review.',
                ], 422);
            }

            $authUserId = auth()->check() ? (int) auth()->id() : 0;
            if ($authUserId > 0) {
                $reviewerUserId = $authUserId;
            } else {
                $baseReviewer = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $reviewerName)));
                $matched = null;
                foreach (($snapshot['user'] ?? []) as $uRow) {
                    $uBase = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) ($uRow['Username'] ?? ''))));
                    if ($uBase !== '' && $uBase === $baseReviewer) {
                        $matched = $uRow;
                        break;
                    }
                }
                if (! $matched) {
                    foreach (($snapshot['user'] ?? []) as $uRow) {
                        if (strcasecmp((string) ($uRow['Role'] ?? ''), $reviewerRole) === 0) {
                            $matched = $uRow;
                            break;
                        }
                    }
                }
                $reviewerUserId = (int) ($matched['User_Id'] ?? ($isDirectorStage ? 2 : 1));
            }

            $updatedReq = LocalBackupStore::upsert($key, 'welfare-request', 'Request_Id', [
                'Status' => $status,
            ], $requestId, $defaults);

            if (! $isDirectorStage || $isDirectorInventoryStage) {
                $snapshot = LocalBackupStore::read($key, $defaults);
                foreach ($snapshot['request-item'] ?? [] as $idx => $ri) {
                    if ((int) ($ri['Request_Id'] ?? 0) === $requestId) {
                        $qtyReq = (int) ($ri['Quantity_Requested'] ?? 1);
                        $snapshot['request-item'][$idx]['Quantity_Approved'] = $isApproved ? $qtyReq : 0;
                        if (! $isDirectorInventoryStage || ! $isApproved) {
                            $snapshot['request-item'][$idx]['Quantity_Fulfilled'] = $isApproved ? $qtyReq : 0;
                        }
                    }
                }
                LocalBackupStore::write($key, $snapshot);
            }

            $approval = LocalBackupStore::upsert($key, 'approval-history', 'Approval_Id', [
                'Decision' => $decisionLabel,
                'Decision_Date' => $now,
                'User_Id' => $reviewerUserId,
                'Request_Id' => $requestId,
            ], null, $defaults);

            $notification = LocalBackupStore::upsert($key, 'notification', 'Notification_Id', [
                'Message' => mb_substr($notifMsg, 0, 500),
                'Status' => 'Unread',
                'User_Id' => $reviewerUserId,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'request' => $updatedReq,
                'approval' => $approval,
                'notification' => $notification,
                'backup_failover' => true,
            ]);
        }
    }

    public function receiveRequest(Request $request, WelfareRequestRecords $records)
    {
        $data = $request->validate([
            'request_id' => 'required|integer|min:1',
            'received_by' => 'nullable|string|max:100',
        ]);

        $requestId = (int) $data['request_id'];
        try {
            $records->statement(
                'UPDATE dbo.Welfare_Request SET Status = @Status WHERE Request_Id = @Request_Id',
                ['Status' => 'Received', 'Request_Id' => $requestId]
            );
            $records->statement(
                'UPDATE dbo.Request_Item SET Quantity_Approved = CASE WHEN Quantity_Approved = 0 THEN Quantity_Requested ELSE Quantity_Approved END, Quantity_Fulfilled = Quantity_Requested WHERE Request_Id = @Request_Id',
                ['Request_Id' => $requestId]
            );

            $items = $records->query('SELECT * FROM dbo.Request_Item WHERE Request_Id = @Request_Id', ['Request_Id' => $requestId]);
            if (! empty($items)) {
                try {
                    $invDb = app(\App\Services\InventoryRecords::class)->db();
                    foreach ($items as $ri) {
                        $qty = (int) ($ri['Quantity_Requested'] ?? 0);
                        if ($qty > 0 && ! empty($ri['Item_Id'])) {
                            $invDb->table('inventory')
                                ->where('item_id', (int) $ri['Item_Id'])
                                ->increment('quantity', $qty);
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $user = $records->findOrCreateUser($data['received_by'] ?? 'Nurse Mary', 'Staff');
            $notif = $records->createNotification("WR #{$requestId} supplies received and added to inventory.", (int) $user['User_Id'], 'Unread');
            $records->snapshot();

            return response()->json([
                'saved' => true,
                'notification' => $notif,
            ]);
        } catch (\Throwable $e) {
            $defaults = WelfareRequestRecords::defaultSnapshot();
            $key = WelfareRequestRecords::BACKUP_KEY;
            LocalBackupStore::upsert($key, 'welfare-request', 'Request_Id', ['Status' => 'Received'], $requestId, $defaults);
            $notif = LocalBackupStore::upsert($key, 'notification', 'Notification_Id', [
                'Message' => "WR #{$requestId} supplies received and added to inventory.",
                'Status' => 'Unread',
                'User_Id' => 2,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'notification' => $notif,
                'backup_failover' => true,
            ]);
        }
    }

    public function registerUser(Request $request, WelfareRequestRecords $records)
    {
        $data = $request->validate([
            'username' => 'required|string|max:100',
            'role' => 'nullable|string|max:50',
            'email' => 'nullable|string|max:254',
            'password' => 'nullable|string|min:8|max:255',
            'admin_id' => 'nullable|string|max:50',
            'staff_id' => 'nullable|integer|min:1',
            'orphanage_id' => 'nullable|integer|min:1',
            'orphanage_name' => 'nullable|string|max:150',
        ]);

        $plainName = trim($data['username']);
        $displayUsername = $plainName;
        if (! empty($data['admin_id']) && stripos($displayUsername, $data['admin_id']) === false) {
            $displayUsername = mb_substr("{$displayUsername} ({$data['admin_id']})", 0, 100);
        }

        $role = $data['role'] ?? 'Admin';
        $orphanageId = isset($data['orphanage_id']) ? (int) $data['orphanage_id'] : null;
        $orphanageName = ! empty($data['orphanage_name']) ? trim((string) $data['orphanage_name']) : null;
        $directory = app(\App\Services\OrphanageDirectory::class);
        if ($orphanageId !== null) {
            $masterHome = $directory->findById($orphanageId);
            if ($masterHome && ! empty($masterHome['Orphanage_Name'])) {
                $orphanageName = trim((string) $masterHome['Orphanage_Name']);
            }
        } elseif ($orphanageName !== null) {
            $masterHome = $directory->findOrCreate($orphanageName, '');
            if (! empty($masterHome['Orphanage_Id'])) {
                $orphanageId = (int) $masterHome['Orphanage_Id'];
            }
            if (! empty($masterHome['Orphanage_Name'])) {
                $orphanageName = trim((string) $masterHome['Orphanage_Name']);
            }
        }
        $orphanageSuffix = $orphanageName ? " · Orphanage: {$orphanageName}" : '';
        $notifMsg = "New {$role} account provisioned: {$displayUsername}".(! empty($data['email']) ? " ({$data['email']})" : '').$orphanageSuffix;

        try {
            $user = $records->upsertAuthUser(
                $displayUsername,
                $role,
                ! empty($data['email']) ? (string) $data['email'] : null,
                ! empty($data['password']) ? (string) $data['password'] : null
            );
            unset($user['Password'], $user['Remember_Token']);
            $notification = $records->createNotification(mb_substr($notifMsg, 0, 500), (int) $user['User_Id'], 'Unread');
            $records->snapshot();

            if ($orphanageId !== null || $orphanageName !== null) {
                $user['Orphanage_Id'] = $orphanageId;
                $user['Orphanage_Name'] = $orphanageName;
                LocalBackupStore::upsert(WelfareRequestRecords::BACKUP_KEY, 'user', 'User_Id', [
                    'Username' => $user['Username'] ?? $displayUsername,
                    'Role' => $user['Role'] ?? $role,
                    'Email' => $user['Email'] ?? (! empty($data['email']) ? strtolower(trim((string) $data['email'])) : null),
                    'Orphanage_Id' => $orphanageId,
                    'Orphanage_Name' => $orphanageName,
                ], isset($user['User_Id']) ? (int) $user['User_Id'] : null, WelfareRequestRecords::defaultSnapshot());
            }

            if (strcasecmp($role, 'Staff') === 0 && ! empty($user['User_Id'])) {
                try {
                    $staffDb = app(\App\Services\StaffVolunteerRecords::class)->db();
                    if (! empty($data['staff_id'])) {
                        $staffDb->table('staff')
                            ->where('Staff_Id', (int) $data['staff_id'])
                            ->update(['User_Id' => (int) $user['User_Id']]);
                    } else {
                        $staffDb->table('staff')
                            ->whereNull('User_Id')
                            ->whereRaw('LOWER(Name) = LOWER(?)', [$plainName])
                            ->update(['User_Id' => (int) $user['User_Id']]);
                    }
                } catch (\Throwable) {
                }
            }

            return response()->json([
                'saved' => true,
                'user' => $user,
                'notification' => $notification,
            ]);
        } catch (\Throwable $e) {
            $defaults = WelfareRequestRecords::defaultSnapshot();
            $key = WelfareRequestRecords::BACKUP_KEY;
            $emailVal = ! empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;
            $user = LocalBackupStore::findOrCreateBy($key, 'user', 'User_Id', 'Username', $displayUsername, [
                'Username' => $displayUsername,
                'Role' => $role,
                'Email' => $emailVal,
                'Orphanage_Id' => $orphanageId,
                'Orphanage_Name' => $orphanageName,
            ], $defaults);
            if ($orphanageId !== null || $orphanageName !== null || $emailVal !== null) {
                $user = LocalBackupStore::upsert($key, 'user', 'User_Id', [
                    'Username' => $user['Username'] ?? $displayUsername,
                    'Role' => $user['Role'] ?? $role,
                    'Email' => $emailVal ?? ($user['Email'] ?? null),
                    'Orphanage_Id' => $orphanageId,
                    'Orphanage_Name' => $orphanageName,
                ], isset($user['User_Id']) ? (int) $user['User_Id'] : null, $defaults);
            }
            $notification = LocalBackupStore::upsert($key, 'notification', 'Notification_Id', [
                'Message' => mb_substr($notifMsg, 0, 500),
                'Status' => 'Unread',
                'User_Id' => (int) ($user['User_Id'] ?? 1),
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'user' => $user,
                'notification' => $notification,
                'backup_failover' => true,
            ]);
        }
    }

    public function markNotificationsRead(Request $request, WelfareRequestRecords $records)
    {
        $notificationId = $request->input('notification_id');
        try {
            if ($notificationId) {
                $records->statement(
                    "UPDATE dbo.Notification SET Status = 'Read' WHERE Notification_Id = @Id",
                    ['Id' => (int) $notificationId]
                );
            } else {
                $records->statement("UPDATE dbo.Notification SET Status = 'Read' WHERE Status <> 'Read'");
            }
            $records->snapshot();
        } catch (\Throwable $e) {
            $defaults = WelfareRequestRecords::defaultSnapshot();
            $key = WelfareRequestRecords::BACKUP_KEY;
            $snapshot = LocalBackupStore::read($key, $defaults);
            foreach ($snapshot['notification'] ?? [] as $idx => $n) {
                if (! $notificationId || (int) ($n['Notification_Id'] ?? 0) === (int) $notificationId) {
                    $snapshot['notification'][$idx]['Status'] = 'Read';
                }
            }
            LocalBackupStore::write($key, $snapshot);
        }

        return response()->json(['saved' => true]);
    }

    public function save(Request $request, string $resource, WelfareRequestRecords $records)
    {
        [$table, $key] = $records->definition($resource);
        $data = $request->validate($records->rules($resource));
        $id = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;

        if ($resource === 'approval-history' && empty($data['Decision_Date'])) {
            $data['Decision_Date'] = now()->format('Y-m-d H:i:s');
        }
        if ($resource === 'welfare-request' && empty($data['Request_Date'])) {
            $data['Request_Date'] = now()->format('Y-m-d H:i:s');
        }
        if ($resource === 'request-item') {
            $data['Quantity_Approved'] = $data['Quantity_Approved'] ?? 0;
            $data['Quantity_Fulfilled'] = $data['Quantity_Fulfilled'] ?? 0;
        }

        try {
            if ($id) {
                $sets = [];
                $params = ['Record_Id' => (int) $id];
                foreach ($data as $col => $val) {
                    $sets[] = "{$col} = @{$col}";
                    $params[$col] = $val;
                }
                $setClause = implode(', ', $sets);
                $rows = $records->query(
                    "UPDATE {$table} SET {$setClause} OUTPUT INSERTED.* WHERE {$key} = @Record_Id",
                    $params
                );
                abort_if(empty($rows), 404);

                return response()->json(['record' => $rows[0]]);
            }

            $cols = array_keys($data);
            $colList = implode(', ', $cols);
            $paramList = implode(', ', array_map(fn ($c) => '@'.$c, $cols));

            $rows = $records->query(
                "INSERT INTO {$table} ({$colList}) OUTPUT INSERTED.* VALUES ({$paramList})",
                $data
            );

            return response()->json(['record' => $rows[0] ?? null]);
        } catch (\Throwable $e) {
            $row = LocalBackupStore::upsert(
                WelfareRequestRecords::BACKUP_KEY,
                $resource,
                $key,
                $data,
                $id ? (int) $id : null,
                WelfareRequestRecords::defaultSnapshot()
            );

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }
}
