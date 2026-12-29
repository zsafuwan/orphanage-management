<?php

namespace App\Http\Controllers;

use App\Services\WelfareRequestRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class AuditLogController extends Controller
{
    public function index()
    {
        return view('portal.audit-logs');
    }

    public function data(Request $request, WelfareRequestRecords $sqlsrv): JsonResponse
    {
        $limit = max(50, min(500, (int) $request->query('limit', 250)));
        $events = [];
        $sources = ['pgsql' => false, 'sqlsrv' => false];

        // Build user lookup map (email -> "Name (Role)", id -> "Name (Role)") from cached snapshot
        $userByEmail = [];
        $userById = [];
        try {
            $snap = $sqlsrv->snapshot();
            foreach ($snap['user'] ?? [] as $u) {
                $uArr = (array) $u;
                $rawName = trim((string) ($uArr['Username'] ?? ''));
                $cleanName = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $rawName)) ?: $rawName;
                $role = trim((string) ($uArr['Role'] ?? 'User'));
                $label = $cleanName !== '' ? "{$cleanName} ({$role})" : "User #{$uArr['User_Id']} ({$role})";

                $email = strtolower(trim((string) ($uArr['Email'] ?? '')));
                if ($email !== '') {
                    $userByEmail[$email] = ['label' => $label, 'email' => $email, 'role' => $role];
                }
                $uid = (int) ($uArr['User_Id'] ?? 0);
                if ($uid > 0) {
                    $userById[$uid] = ['label' => $label, 'email' => $email, 'role' => $role];
                }
            }
        } catch (Throwable) {
            // Continue with raw actor fallback
        }

        // 1. Primary append-only PostgreSQL security_audit_log
        try {
            $pgRows = DB::connection('pgsql')->select(
                'SELECT audit_id, event_time, db_user, table_name, operation, record_id, old_data, new_data, client_ip
                 FROM security_audit_log
                 ORDER BY audit_id DESC
                 LIMIT ?',
                [$limit]
            );

            $sources['pgsql'] = true;

            foreach ($pgRows as $row) {
                $rawOp = strtoupper(trim((string) ($row->operation ?? 'EVENT')));
                $table = trim((string) ($row->table_name ?? 'system'));
                $recordId = trim((string) ($row->record_id ?? ''));
                $dbUser = trim((string) ($row->db_user ?? 'postgres'));

                $oldData = $this->decodeJson($row->old_data ?? null);
                $newData = $this->decodeJson($row->new_data ?? null);

                $actorInfo = $this->resolveActor($rawOp, $recordId, $dbUser, $newData, $userByEmail, $userById);
                $action = $this->normalizeAction($rawOp);
                $status = $this->resolveStatus($rawOp);
                $moduleTarget = $this->formatModuleTarget($table, $recordId, $rawOp);
                $description = $this->describeAction($rawOp, $table, $recordId, $newData, $oldData);

                $events[] = [
                    'id' => 'PG-'.$row->audit_id,
                    'raw_id' => (int) $row->audit_id,
                    'source' => 'PostgreSQL',
                    'timestamp' => (string) ($row->event_time ?? ''),
                    'actor' => $actorInfo['label'],
                    'actor_sub' => $actorInfo['sub'],
                    'db_user' => $dbUser,
                    'action' => $action,
                    'raw_operation' => $rawOp,
                    'module_target' => $moduleTarget,
                    'resource' => $table,
                    'record_id' => $recordId !== '' ? $recordId : '—',
                    'description' => $description,
                    'status' => $status,
                    'client_ip' => trim((string) ($row->client_ip ?? '')) ?: '127.0.0.1',
                    'old_data' => $oldData,
                    'new_data' => $newData,
                ];
            }
        } catch (Throwable) {
            // PostgreSQL audit table unavailable
        }

        // 2. Secondary SQL Server dbo.Security_Audit_Log
        try {
            $sqlRows = $sqlsrv->query(
                "SELECT TOP 60 Audit_Id, Event_Time, Db_User, Table_Name, Operation, Record_Id, Details
                 FROM dbo.Security_Audit_Log
                 ORDER BY Audit_Id DESC"
            );

            $sources['sqlsrv'] = true;

            foreach ($sqlRows as $row) {
                $rawOp = strtoupper(trim((string) ($row['Operation'] ?? 'EVENT')));
                $table = trim((string) ($row['Table_Name'] ?? 'dbo.System'));
                $recordId = trim((string) ($row['Record_Id'] ?? ''));
                $dbUser = trim((string) ($row['Db_User'] ?? 'sqlsrv'));
                $details = $row['Details'] ?? null;
                $parsedDetails = is_string($details) ? ($this->decodeJson($details) ?? ['details' => $details]) : $details;

                $actorInfo = $this->resolveActor($rawOp, $recordId, $dbUser, $parsedDetails, $userByEmail, $userById);
                $action = $this->normalizeAction($rawOp);
                $status = $this->resolveStatus($rawOp);
                $moduleTarget = $this->formatModuleTarget($table, $recordId, $rawOp);
                $description = $this->describeAction($rawOp, $table, $recordId, $parsedDetails, null);

                $events[] = [
                    'id' => 'SQL-'.($row['Audit_Id'] ?? '0'),
                    'raw_id' => (int) ($row['Audit_Id'] ?? 0),
                    'source' => 'SQL Server',
                    'timestamp' => (string) ($row['Event_Time'] ?? ''),
                    'actor' => $actorInfo['label'],
                    'actor_sub' => $actorInfo['sub'],
                    'db_user' => $dbUser,
                    'action' => $action,
                    'raw_operation' => $rawOp,
                    'module_target' => $moduleTarget,
                    'resource' => $table,
                    'record_id' => $recordId !== '' ? $recordId : '—',
                    'description' => $description,
                    'status' => $status,
                    'client_ip' => 'SQL Server Trigger',
                    'old_data' => null,
                    'new_data' => $parsedDetails,
                ];
            }
        } catch (Throwable) {
            // SQL Server offline or audit table empty
        }

        usort($events, fn (array $a, array $b) => strcmp($b['timestamp'], $a['timestamp']));

        return response()->json([
            'events' => array_values($events),
            'sources' => $sources,
            'total' => count($events),
            'generated_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    private function resolveActor(string $rawOp, string $recordId, string $dbUser, mixed $newData, array $userByEmail, array $userById): array
    {
        $candidateEmail = '';
        if (in_array($rawOp, ['LOGIN_SUCCESS', 'LOGIN_FAILED', 'ACCOUNT_LOCKED', 'PASSWORD_CHANGED', 'PROFILE_UPDATED'], true) && str_contains($recordId, '@')) {
            $candidateEmail = strtolower($recordId);
        } elseif (is_array($newData) && ! empty($newData['email'])) {
            $candidateEmail = strtolower(trim((string) $newData['email']));
        } elseif (is_array($newData) && ! empty($newData['Email'])) {
            $candidateEmail = strtolower(trim((string) $newData['Email']));
        }

        if ($candidateEmail !== '' && isset($userByEmail[$candidateEmail])) {
            return [
                'label' => $userByEmail[$candidateEmail]['label'],
                'sub' => $candidateEmail,
            ];
        }

        if (is_array($newData) && ! empty($newData['User_Id']) && isset($userById[(int) $newData['User_Id']])) {
            $u = $userById[(int) $newData['User_Id']];

            return ['label' => $u['label'], 'sub' => $u['email'] ?: 'ID #'.$newData['User_Id']];
        }

        if ($candidateEmail !== '') {
            return ['label' => $candidateEmail, 'sub' => 'Account'];
        }

        return ['label' => "{$dbUser} (System)", 'sub' => 'DB Trigger'];
    }

    private function normalizeAction(string $rawOp): string
    {
        return match (true) {
            $rawOp === 'INSERT' => 'CREATED',
            $rawOp === 'UPDATE' || $rawOp === 'PASSWORD_CHANGED' || $rawOp === 'PROFILE_UPDATED' => 'UPDATED',
            $rawOp === 'DELETE' => 'DELETED',
            str_starts_with($rawOp, 'LOGIN') => 'LOGIN',
            str_contains($rawOp, 'LOCK') => 'LOCKED',
            default => $rawOp,
        };
    }

    private function resolveStatus(string $rawOp): string
    {
        if (str_contains($rawOp, 'DENIED') || str_contains($rawOp, 'LOCK')) {
            return 'Denied';
        }
        if (str_contains($rawOp, 'FAIL') || str_contains($rawOp, 'ERROR')) {
            return 'Failed';
        }

        return 'Success';
    }

    private function formatModuleTarget(string $table, string $recordId, string $rawOp): string
    {
        if (str_starts_with($rawOp, 'LOGIN') || str_contains($rawOp, 'LOCK')) {
            return 'Authentication · User Account';
        }

        $clean = strtolower(preg_replace('/^dbo\./i', '', trim($table)));
        $label = match ($clean) {
            'child' => 'Child Welfare',
            'organization' => 'Organization',
            'orphanage' => 'Orphanage',
            'medical_record' => 'Medical Record',
            'health_appointment' => 'Health Appointment',
            'education_record' => 'Academic Record',
            'subject' => 'Subject',
            'subject_result' => 'Subject Grade',
            'welfare_followup' => 'Welfare Follow-Up',
            'welfare_request' => 'Welfare Request',
            'request_item' => 'Supply Request Item',
            'approval_history' => 'Approval History',
            'user' => 'User Profile',
            'inventory' => 'Inventory',
            'donation' => 'Donation',
            'donor' => 'Donor',
            'staff' => 'Staff Profile',
            'volunteer' => 'Volunteer',
            'event' => 'Volunteer Event',
            default => ucwords(str_replace('_', ' ', $clean ?: 'System')),
        };

        if ($recordId !== '' && ctype_digit($recordId)) {
            return "{$label} #{$recordId}";
        }

        return $label;
    }

    private function describeAction(string $rawOp, string $table, string $recordId, mixed $newData, mixed $oldData): string
    {
        if ($rawOp === 'LOGIN_SUCCESS') {
            return 'Signed in to portal';
        }
        if ($rawOp === 'LOGIN_FAILED') {
            return 'Failed sign-in attempt (invalid credentials)';
        }
        if ($rawOp === 'PASSWORD_CHANGED') {
            return 'Changed account password';
        }
        if ($rawOp === 'PROFILE_UPDATED') {
            return 'Updated profile details';
        }
        if (str_contains($rawOp, 'LOCK')) {
            return 'Account temporarily locked after failed login attempts';
        }

        $cleanTable = strtolower(preg_replace('/^dbo\./i', '', trim($table)));
        $noun = match ($cleanTable) {
            'child' => 'child record',
            'organization' => 'organization',
            'orphanage' => 'orphanage',
            'medical_record' => 'medical record',
            'health_appointment' => 'health appointment',
            'education_record' => 'academic record',
            'subject' => 'subject',
            'subject_result' => 'subject grade',
            'welfare_followup' => 'welfare follow-up',
            'welfare_request' => 'welfare request',
            'request_item' => 'supply request item',
            'approval_history' => 'approval decision',
            'user' => 'user account',
            'inventory' => 'inventory item',
            'donation' => 'donation',
            'donor' => 'donor profile',
            'staff' => 'staff profile',
            'volunteer' => 'volunteer profile',
            'event' => 'volunteer event',
            default => str_replace('_', ' ', $cleanTable ?: 'record'),
        };

        $verb = match ($rawOp) {
            'INSERT' => 'Created',
            'UPDATE' => 'Updated',
            'DELETE' => 'Deleted',
            default => ucfirst(strtolower(str_replace('_', ' ', $rawOp))),
        };

        $src = is_array($newData) ? $newData : (is_array($oldData) ? $oldData : []);
        $detail = '';
        foreach (['Child_Name', 'Organization_Name', 'Medical_Diagnosis', 'Appointment_Purpose', 'Subject_Name', 'Username', 'Name', 'Status'] as $field) {
            if (! empty($src[$field]) && is_scalar($src[$field])) {
                $detail = mb_substr(trim((string) $src[$field]), 0, 42);
                break;
            }
        }

        $idSuffix = ($recordId !== '' && ctype_digit($recordId)) ? " #{$recordId}" : '';

        return $detail !== ''
            ? "{$verb} {$noun}{$idSuffix} ({$detail})"
            : "{$verb} {$noun}{$idSuffix}";
    }

    private function decodeJson(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : ['raw' => $value];
    }
}
