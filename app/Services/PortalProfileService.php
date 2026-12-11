<?php

namespace App\Services;

use App\Auth\SqlsrvUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PortalProfileService
{
    private const STORE_PATH = 'app/user_profiles.json';

    public function __construct(
        private WelfareRequestRecords $welfare,
        private StaffVolunteerRecords $staffRecords,
    ) {}

    public function buildBasic(?Authenticatable $user, string $portalView = 'admin'): array
    {
        if (! $user) {
            $fallbackView = in_array($portalView, ['director', 'staff', 'admin'], true) ? $portalView : 'admin';

            return [
                'is_authenticated' => false,
                'user_id' => null,
                'full_name' => 'Guest Account',
                'raw_username' => 'guest',
                'username' => 'guest',
                'initials' => 'GU',
                'staff_code' => 'GUEST',
                'extracted_code' => null,
                'role_raw' => ucfirst($fallbackView),
                'role_label' => ucfirst($fallbackView),
                'short_role' => ucfirst($fallbackView),
                'access_level' => 'Guest Preview',
                'rbac_tier' => 'Guest',
                'default_view' => $fallbackView,
                'profile_route' => $fallbackView === 'director'
                    ? route('director.profile')
                    : ($fallbackView === 'staff' ? route('staff.profile') : route('profile')),
                'email' => 'Not signed in',
                'phone' => 'Not set',
                'affiliation' => 'HopeHaven Orphanage',
                'address' => 'Not set',
                'ward' => 'Not assigned',
                'position' => ucfirst($fallbackView),
                'shift_status' => 'Off Duty',
                'shift_label' => 'Not assigned',
                'shift_note' => '',
                'resume' => null,
                'updated_at' => null,
            ];
        }

        $userId = (int) $user->getAuthIdentifier();
        $rawUsername = trim((string) ($user->name ?? ''));
        $fullName = $rawUsername !== '' ? $rawUsername : 'User #'.$userId;
        $extractedCode = null;

        if (preg_match('/^(.*?)\s*\(([A-Z]{2,6}-[A-Z0-9-]+)\)\s*$/i', $rawUsername, $m)) {
            $parsedName = trim($m[1]);
            $fullName = $parsedName !== '' ? $parsedName : $rawUsername;
            $extractedCode = strtoupper(trim($m[2]));
        }

        $rawRole = trim((string) ($user->role ?? $portalView));
        $roleMeta = $this->resolveRoleMeta($rawRole);
        $staffCode = $extractedCode ?: sprintf('%s-%04d', $roleMeta['code_prefix'], $userId);
        $email = trim((string) ($user->email ?? ''));
        $meta = $this->readMeta($userId);

        $metaStr = fn (string $key, string $default): string => (
            isset($meta[$key]) && trim((string) $meta[$key]) !== ''
                ? trim((string) $meta[$key])
                : $default
        );

        $orgDefaults = ['affiliation' => 'HopeHaven Orphanage', 'address' => 'Not set', 'phone' => 'Not set'];
        if ($roleMeta['default_view'] === 'admin' && (empty($meta['affiliation']) || empty($meta['address']) || empty($meta['phone']))) {
            try {
                $org = DB::connection('pgsql')->table('Organization')->orderBy('Organization_Id')->first();
                if ($org) {
                    if (! empty($org->Organization_Name)) {
                        $orgDefaults['affiliation'] = trim((string) $org->Organization_Name);
                    }
                    if (! empty($org->Organization_Address)) {
                        $orgDefaults['address'] = trim((string) $org->Organization_Address);
                    }
                    if (! empty($org->Organization_ConNum)) {
                        $orgDefaults['phone'] = trim((string) $org->Organization_ConNum);
                    }
                }
            } catch (\Throwable) {
            }
        }

        $userPhone = $user instanceof SqlsrvUser && ! empty($user->phone) ? trim((string) $user->phone) : '';

        $derivedHandle = $email !== ''
            ? (string) strstr($email, '@', true)
            : strtolower((string) preg_replace('/[^a-z0-9]+/i', '.', $fullName));
        $derivedHandle = trim($derivedHandle, '.');
        if ($derivedHandle === '') {
            $derivedHandle = 'user.'.$userId;
        }

        $usernameHandle = trim($metaStr('username', $derivedHandle), ". \t\n\r\0\x0B");
        if ($usernameHandle === '') {
            $usernameHandle = $derivedHandle;
        }

        return [
            'is_authenticated' => true,
            'user_id' => $userId,
            'full_name' => $fullName,
            'raw_username' => $rawUsername,
            'username' => $usernameHandle,
            'initials' => $this->computeInitials($fullName),
            'staff_code' => $staffCode,
            'extracted_code' => $extractedCode,
            'role_raw' => $rawRole !== '' ? $rawRole : $roleMeta['short_role'],
            'role_label' => $roleMeta['role_label'],
            'short_role' => $roleMeta['short_role'],
            'access_level' => $roleMeta['access_level'],
            'rbac_tier' => $roleMeta['rbac_tier'],
            'default_view' => $roleMeta['default_view'],
            'profile_route' => $roleMeta['profile_route'],
            'email' => $email !== '' ? $email : 'Not set',
            'phone' => $userPhone !== '' ? $userPhone : $metaStr('phone', $orgDefaults['phone']),
            'affiliation' => $metaStr('affiliation', $orgDefaults['affiliation']),
            'address' => $metaStr('address', $orgDefaults['address']),
            'ward' => $metaStr('ward', 'Not assigned'),
            'position' => $metaStr('position', $roleMeta['role_label']),
            'shift_status' => $metaStr('shift_status', 'On Duty'),
            'shift_label' => $metaStr('shift_label', 'Standard Roster'),
            'shift_note' => isset($meta['shift_note']) ? (string) $meta['shift_note'] : '',
            'resume' => null,
            'updated_at' => $meta['updated_at'] ?? null,
        ];
    }

    public function buildFull(?Authenticatable $user, string $portalView = 'admin'): array
    {
        $profile = $this->buildBasic($user, $portalView);
        $profile['qualifications'] = [];
        $profile['recent_activity'] = [];

        if (! $profile['is_authenticated'] || empty($profile['user_id'])) {
            return $profile;
        }

        $userId = (int) $profile['user_id'];
        $meta = $this->readMeta($userId);
        $isStaff = ($profile['default_view'] ?? '') === 'staff';
        $orphanageId = null;
        $backupOrphanageName = null;
        $snapshot = [];
        $resolvedOrphanageName = null;

        // 1. Backup store orphanage metadata (when assigned during registration)
        try {
            $snapshot = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY, WelfareRequestRecords::defaultSnapshot());

            foreach ($snapshot['user'] ?? [] as $uRow) {
                if ((int) ($uRow['User_Id'] ?? 0) === $userId) {
                    if (isset($uRow['Orphanage_Id']) && (int) $uRow['Orphanage_Id'] > 0) {
                        $orphanageId = (int) $uRow['Orphanage_Id'];
                    }
                    if (! empty($uRow['Orphanage_Name'])) {
                        $backupOrphanageName = trim((string) $uRow['Orphanage_Name']);
                        if (! $isStaff && empty($meta['affiliation'])) {
                            $profile['affiliation'] = $backupOrphanageName;
                        }
                    }
                    break;
                }
            }
        } catch (\Throwable) {
        }

        // 2. MySQL staff enrichment (contact, position/ward, qualifications, duty schedule, orphanage)
        try {
            $db = $this->staffRecords->db();
            $staffRow = $db->table('staff')->where('User_Id', $userId)->first();
            if (! $staffRow && $profile['full_name'] !== '') {
                $staffRow = $db->table('staff')
                    ->whereRaw('LOWER(Name) = LOWER(?)', [$profile['full_name']])
                    ->first();
            }

            if ($staffRow) {
                if (! empty($staffRow->Orphanage_Id) && (int) $staffRow->Orphanage_Id > 0) {
                    $orphanageId = (int) $staffRow->Orphanage_Id;
                }
                if (empty($meta['phone']) && ! empty($staffRow->Contact_Number)) {
                    $profile['phone'] = trim((string) $staffRow->Contact_Number);
                }
                if (empty($meta['position']) && ! empty($staffRow->Position)) {
                    $profile['position'] = trim((string) $staffRow->Position);
                }
                if (empty($meta['ward']) && ! empty($staffRow->Position)) {
                    $profile['ward'] = trim((string) $staffRow->Position);
                }

                $staffId = (int) ($staffRow->Staff_Id ?? 0);
                if ($staffId > 0) {
                    $profile['resume'] = app(StaffResumes::class)->findForStaff($staffId, $db);
                    $qualQuery = $db->table('staff_qualification as sq')
                        ->join('qualification as q', 'q.Qualification_id', '=', 'sq.Qualification_Id')
                        ->where('sq.Staff_Id', $staffId);
                    try {
                        if (! empty($db->select("SHOW COLUMNS FROM `qualification` LIKE 'Resume_Path'"))) {
                            $qualQuery->whereNull('q.Resume_Path');
                        }
                    } catch (\Throwable) {
                    }
                    $quals = $qualQuery
                        ->select(['q.Qualification_name as name', 'sq.Year_Obtained as year'])
                        ->get();

                    foreach ($quals as $q) {
                        $profile['qualifications'][] = [
                            'name' => (string) ($q->name ?? 'Certification'),
                            'year' => $q->year ? (string) $q->year : null,
                        ];
                    }

                    $duty = $db->table('duty_assignment as da')
                        ->join('duty as d', 'd.Duty_Id', '=', 'da.Duty_Id')
                        ->where('da.Staff_Id', $staffId)
                        ->orderByDesc('da.Assignment_date')
                        ->select(['d.Duty_name as name', 'da.Assignment_date as date'])
                        ->first();

                    if ($duty && ! empty($duty->name)) {
                        $profile['shift_label'] = trim((string) $duty->name)
                            .(! empty($duty->date) ? ' ('.$duty->date.')' : '');
                    }
                }
            }
        } catch (\Throwable) {
        }

        // 3. SQL Server notifications for recent activity
        $notifs = [];
        try {
            $notifs = $this->welfare->recentNotificationsForUser($userId, 5);
            foreach ($notifs as $row) {
                $status = (string) ($row['Status'] ?? 'Logged');
                $profile['recent_activity'][] = [
                    'title' => (string) ($row['Message'] ?? 'Account notification'),
                    'meta' => 'Status: '.$status.' • Notification #'.($row['Notification_Id'] ?? ''),
                    'color' => strcasecmp($status, 'Unread') === 0 ? '#10b981' : '#8b5cf6',
                ];
            }
        } catch (\Throwable) {
        }

        // 4. Resolve canonical orphanage name & address from OrphanageDirectory / Director / backup / notifications
        if ($orphanageId !== null && $orphanageId > 0) {
            try {
                $homeRow = app(OrphanageDirectory::class)->findById($orphanageId);
                if ($homeRow) {
                    if (! empty($homeRow['Orphanage_Name'])) {
                        $resolvedOrphanageName = trim((string) $homeRow['Orphanage_Name']);
                    }
                    if (empty($meta['address']) && ! empty($homeRow['Orphanage_Address'])) {
                        $profile['address'] = trim((string) $homeRow['Orphanage_Address']);
                    }
                }
            } catch (\Throwable) {
            }

            if ($resolvedOrphanageName === null) {
                foreach ($snapshot['user'] ?? [] as $dirRow) {
                    if (
                        strcasecmp((string) ($dirRow['Role'] ?? ''), 'Director') === 0
                        && (int) ($dirRow['Orphanage_Id'] ?? 0) === $orphanageId
                    ) {
                        $dirOrphName = trim((string) ($dirRow['Orphanage_Name'] ?? ''));
                        if ($dirOrphName !== '') {
                            $resolvedOrphanageName = $dirOrphName;
                            break;
                        }
                        $dirId = (int) ($dirRow['User_Id'] ?? 0);
                        if ($dirId > 0) {
                            $dirMeta = $this->readMeta($dirId);
                            if (! empty($dirMeta['affiliation'])) {
                                $resolvedOrphanageName = trim((string) $dirMeta['affiliation']);
                                break;
                            }
                        }
                    }
                }
            }
        }

        if ($resolvedOrphanageName === null && $backupOrphanageName !== null && $backupOrphanageName !== '') {
            $stripped = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $backupOrphanageName));
            $resolvedOrphanageName = $stripped !== '' ? $stripped : $backupOrphanageName;
        }

        if ($resolvedOrphanageName === null) {
            $notifMessages = array_map(fn ($r) => (string) ($r['Message'] ?? ''), $notifs);
            foreach ($snapshot['notification'] ?? [] as $nRow) {
                if ((int) ($nRow['User_Id'] ?? 0) === $userId && ! empty($nRow['Message'])) {
                    $notifMessages[] = (string) $nRow['Message'];
                }
            }
            foreach ($notifMessages as $msg) {
                if (preg_match('/Orphanage:\s*(.+)$/i', $msg, $m)) {
                    $candidate = trim($m[1]);
                    if ($candidate !== '') {
                        $stripped = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $candidate));
                        $resolvedOrphanageName = $stripped !== '' ? $stripped : $candidate;
                        break;
                    }
                }
            }
        }

        if ($isStaff) {
            $profile['affiliation'] = ($resolvedOrphanageName !== null && $resolvedOrphanageName !== '')
                ? $resolvedOrphanageName
                : 'Unassigned Orphanage';
        }

        if (empty($profile['recent_activity'])) {
            $profile['recent_activity'][] = [
                'title' => 'Signed in as '.$profile['full_name'].' ('.$profile['role_label'].')',
                'meta' => 'Account ID #'.$userId.' • '.$profile['email'],
                'color' => '#10b981',
            ];
        }

        return $profile;
    }

    public function updateProfile(SqlsrvUser $user, array $input): array
    {
        $basic = $this->buildBasic($user);
        $newFullName = mb_substr(trim((string) ($input['fullname'] ?? $basic['full_name'])), 0, 100);
        if ($newFullName === '') {
            $newFullName = $basic['full_name'];
        }

        $sqlUsername = $newFullName;
        if (! empty($basic['extracted_code']) && stripos($newFullName, $basic['extracted_code']) === false) {
            $sqlUsername = mb_substr("{$newFullName} ({$basic['extracted_code']})", 0, 100);
        }

        $newEmail = array_key_exists('email', $input)
            ? trim((string) $input['email'])
            : ($user->email ?? '');
        $newPhone = array_key_exists('phone', $input)
            ? trim((string) $input['phone'])
            : ($user->phone ?? '');

        $updatedRow = $this->welfare->updateUserProfile(
            $user->id,
            $sqlUsername,
            $newEmail !== '' ? $newEmail : null,
            $newPhone !== '' ? $newPhone : null
        );
        $user->name = (string) ($updatedRow['Username'] ?? $sqlUsername);
        $user->email = isset($updatedRow['Email']) && $updatedRow['Email'] !== ''
            ? (string) $updatedRow['Email']
            : ($newEmail !== '' ? $newEmail : null);
        $user->phone = isset($updatedRow['Phone']) && $updatedRow['Phone'] !== ''
            ? (string) $updatedRow['Phone']
            : ($newPhone !== '' ? $newPhone : null);

        // Best-effort sync to MySQL staff row if one is linked to this User_Id (or matching name)
        try {
            $db = $this->staffRecords->db();
            $staffRow = $db->table('staff')->where('User_Id', $user->id)->first();
            $matchedByName = false;
            if (! $staffRow && ! empty($basic['full_name'])) {
                $staffRow = $db->table('staff')
                    ->whereRaw('LOWER(Name) = LOWER(?)', [$basic['full_name']])
                    ->first();
                $matchedByName = (bool) $staffRow;
            }
            if ($staffRow) {
                $updates = ['Name' => $newFullName];
                if ($matchedByName && empty($staffRow->User_Id)) {
                    $updates['User_Id'] = $user->id;
                }
                if (! empty($input['phone'])) {
                    $updates['Contact_Number'] = mb_substr(trim((string) $input['phone']), 0, 20);
                }
                $db->table('staff')->where('Staff_Id', $staffRow->Staff_Id)->update($updates);
            }
        } catch (\Throwable) {
        }

        $isStaff = ($basic['default_view'] ?? '') === 'staff';
        $metaPatch = ['updated_at' => now()->toDateTimeString()];
        foreach (['username', 'affiliation', 'phone', 'address', 'ward', 'position'] as $field) {
            if ($isStaff && $field === 'affiliation') {
                continue;
            }
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $val = trim((string) $input[$field]);
                if ($field === 'username') {
                    $val = ltrim($val, '@');
                }
                if ($val !== '') {
                    $metaPatch[$field] = $val;
                }
            }
        }

        $this->writeMeta($user->id, $metaPatch);
        if (($basic['default_view'] ?? '') === 'admin') {
            $this->syncOrganizationTable($input, $basic, (string) ($user->email ?? $newEmail));
        }

        return $this->buildFull($user);
    }

    private function syncOrganizationTable(array $input, array $basic, string $email): void
    {
        try {
            $pg = DB::connection('pgsql');
            $existing = $pg->table('Organization')->orderBy('Organization_Id')->first();

            $name = trim((string) ($input['affiliation'] ?? ''));
            if ($name === '') {
                $name = $existing && ! empty($existing->Organization_Name)
                    ? (string) $existing->Organization_Name
                    : (string) ($basic['affiliation'] ?? 'HopeHaven Orphanage');
            }

            $address = trim((string) ($input['address'] ?? ''));
            if ($address === '') {
                $address = $existing && ! empty($existing->Organization_Address)
                    ? (string) $existing->Organization_Address
                    : 'Not set';
            }

            $phone = trim((string) ($input['phone'] ?? ''));
            if ($phone === '') {
                $phone = $existing && ! empty($existing->Organization_ConNum)
                    ? (string) $existing->Organization_ConNum
                    : 'Not set';
            }

            $orgEmail = trim($email);
            if ($orgEmail === '' || in_array($orgEmail, ['Not set', 'Not signed in'], true)) {
                $orgEmail = $existing && ! empty($existing->Organization_Email)
                    ? (string) $existing->Organization_Email
                    : 'care@hopehaven.org';
            }

            $payload = [
                'Organization_Name' => mb_substr($name, 0, 150),
                'Organization_Address' => $address,
                'Organization_ConNum' => mb_substr($phone, 0, 30),
                'Organization_Email' => mb_substr($orgEmail, 0, 254),
            ];

            if ($existing) {
                $pg->table('Organization')
                    ->where('Organization_Id', $existing->Organization_Id)
                    ->update($payload);
            } else {
                $pg->table('Organization')->insert($payload);
            }
        } catch (\Throwable) {
        }
    }

    public function resolveOrCreateStaffIdForUser(SqlsrvUser $user): int
    {
        $profile = $this->buildFull($user, 'staff');
        $userId = (int) $user->id;
        $fullName = trim((string) ($profile['full_name'] ?? ''));
        $db = $this->staffRecords->db();

        $staffRow = $db->table('staff')->where('User_Id', $userId)->first();
        if (! $staffRow && $fullName !== '') {
            $staffRow = $db->table('staff')
                ->whereRaw('LOWER(Name) = LOWER(?)', [$fullName])
                ->first();
            if ($staffRow && empty($staffRow->User_Id)) {
                $db->table('staff')->where('Staff_Id', $staffRow->Staff_Id)->update(['User_Id' => $userId]);
            }
        }

        if ($staffRow) {
            return (int) $staffRow->Staff_Id;
        }

        $orphanageId = null;
        try {
            $snapshot = LocalBackupStore::read(WelfareRequestRecords::BACKUP_KEY, WelfareRequestRecords::defaultSnapshot());
            foreach ($snapshot['user'] ?? [] as $uRow) {
                if ((int) ($uRow['User_Id'] ?? 0) === $userId && ! empty($uRow['Orphanage_Id'])) {
                    $orphanageId = (int) $uRow['Orphanage_Id'];
                    break;
                }
            }
        } catch (\Throwable) {
        }

        $phone = ! empty($profile['phone']) && $profile['phone'] !== 'Not set' ? $profile['phone'] : null;
        $position = ! empty($profile['position']) ? $profile['position'] : 'Caregiver Staff';

        return $this->staffRecords->findOrCreateStaff(
            $fullName !== '' ? $fullName : 'Staff #'.$userId,
            $position,
            $phone,
            $orphanageId,
            $userId
        );
    }

    public function updatePassword(SqlsrvUser $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->getAuthPassword())) {
            throw ValidationException::withMessages([
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        $hashed = Hash::make($newPassword);
        $this->welfare->updateUserPassword($user->id, $hashed);
        $user->password = $hashed;
    }

    public function updateShift(SqlsrvUser $user, ?string $shiftStatus, ?string $shiftNote): array
    {
        $patch = ['updated_at' => now()->toDateTimeString()];
        if ($shiftStatus !== null && trim($shiftStatus) !== '') {
            $patch['shift_status'] = trim($shiftStatus);
        }
        if ($shiftNote !== null) {
            $patch['shift_note'] = trim($shiftNote);
        }

        $this->writeMeta($user->id, $patch);

        return $this->buildFull($user, 'staff');
    }

    private function resolveRoleMeta(string $rawRole): array
    {
        return match (strtolower(trim($rawRole))) {
            'admin', 'administrator' => [
                'role_label' => 'Administrator',
                'short_role' => 'Admin',
                'access_level' => 'Tier 1 (Master)',
                'rbac_tier' => 'RBAC Tier 1',
                'code_prefix' => 'ADM',
                'profile_route' => route('profile'),
                'default_view' => 'admin',
            ],
            'director' => [
                'role_label' => 'Orphanage Director',
                'short_role' => 'Director',
                'access_level' => 'Executive Directorate',
                'rbac_tier' => 'Directorate',
                'code_prefix' => 'DIR',
                'profile_route' => route('director.profile'),
                'default_view' => 'director',
            ],
            'staff', 'staff caregiver', 'caregiver' => [
                'role_label' => 'Staff Caregiver',
                'short_role' => 'Staff',
                'access_level' => 'Staff Caregiver (Tier 2)',
                'rbac_tier' => 'RBAC Tier 2',
                'code_prefix' => 'STF',
                'profile_route' => route('staff.profile'),
                'default_view' => 'staff',
            ],
            'volunteer' => [
                'role_label' => 'Volunteer',
                'short_role' => 'Volunteer',
                'access_level' => 'Volunteer Access',
                'rbac_tier' => 'Volunteer',
                'code_prefix' => 'VOL',
                'profile_route' => route('profile'),
                'default_view' => 'admin',
            ],
            default => [
                'role_label' => $rawRole !== '' ? $rawRole : 'Portal User',
                'short_role' => $rawRole !== '' ? $rawRole : 'User',
                'access_level' => $rawRole !== '' ? $rawRole : 'Standard',
                'rbac_tier' => $rawRole !== '' ? $rawRole : 'Standard',
                'code_prefix' => 'USR',
                'profile_route' => route('profile'),
                'default_view' => 'admin',
            ],
        };
    }

    private function computeInitials(string $fullName): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim($fullName)) ?: []));
        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
        }
        if (count($parts) === 1) {
            return strtoupper(mb_substr($parts[0], 0, 2));
        }

        return 'U';
    }

    private function readAllMeta(): array
    {
        $path = storage_path(self::STORE_PATH);
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function readMeta(int $userId): array
    {
        $all = $this->readAllMeta();
        $entry = $all[(string) $userId] ?? [];

        return is_array($entry) ? $entry : [];
    }

    private function writeMeta(int $userId, array $patch): array
    {
        $path = storage_path(self::STORE_PATH);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $all = $this->readAllMeta();
        $key = (string) $userId;
        $existing = is_array($all[$key] ?? null) ? $all[$key] : [];
        $all[$key] = array_merge($existing, $patch);

        file_put_contents($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $all[$key];
    }
}
