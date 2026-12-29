<?php

namespace App\View\Composers;

use App\Services\LocalBackupStore;
use App\Services\PortalProfileService;
use App\Services\StaffVolunteerRecords;
use App\Services\WelfareRequestRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PortalComposer
{
    private ?array $context = null;

    public function __construct(private PortalProfileService $profiles) {}

    public function compose(View $view): void
    {
        $data = $this->context ??= $this->context();
        $view->with($data);

        if ($view->name() === 'portal.staff-inventory') {
            $children = collect();
            try {
                $query = DB::connection('pgsql')->table('Child')->select('Child_Id', 'Child_Name');
                if ($data['portalOrphanageId']) {
                    $query->where('Orphanage_Id', $data['portalOrphanageId']);
                }
                $children = $query->orderBy('Child_Name')->get();
            } catch (\Throwable) {
                // Keep the supply form available when the care database is offline.
            }
            $view->with('dispenseChildren', $children);
        }
    }

    private function context(): array
    {
        $isDirector = request()->routeIs('director.*') || request()->is('director*') || request('view') === 'director' || request('role') === 'director';
        $isStaff = ! $isDirector && (request()->routeIs('dashboard.staff') || request()->routeIs('staff.*') || request()->routeIs('*.staff') || request('view') === 'staff' || request('role') === 'staff');
        $portalAccount = $this->profiles->buildBasic(auth()->user(), $isDirector ? 'director' : ($isStaff ? 'staff' : 'admin'));
        $allowedPortalView = $portalAccount['is_authenticated'] ? $portalAccount['default_view'] : null;
        $portalOrgName = 'IOWRMS';
        $portalOrgAddress = '';
        $portalOrgPhone = '';
        $portalOrgEmail = '';
        try {
            $orgRow = DB::connection('pgsql')->table('Organization')->orderBy('Organization_Id')->first();
            if ($orgRow) {
                if (! empty($orgRow->Organization_Name)) {
                    $portalOrgName = trim((string) $orgRow->Organization_Name);
                }
                if (! empty($orgRow->Organization_Address)) {
                    $portalOrgAddress = trim((string) $orgRow->Organization_Address);
                }
                if (! empty($orgRow->Organization_ConNum)) {
                    $portalOrgPhone = trim((string) $orgRow->Organization_ConNum);
                }
                if (! empty($orgRow->Organization_Email)) {
                    $portalOrgEmail = trim((string) $orgRow->Organization_Email);
                }
            }
        } catch (\Throwable) {
        }
        $assignedName = '';
        $firstHome = '';
        $portalOrphanageName = '';
        $portalOrphanageAddress = '';
        $portalOrphanageId = '';
        if (! empty($portalAccount['is_authenticated']) && ($isDirector || $isStaff || in_array($portalAccount['default_view'] ?? '', ['director', 'staff'], true))) {
            try {
                $uid = (int) ($portalAccount['user_id'] ?? 0);
                $orphId = null;
                $snap = LocalBackupStore::read(
                    WelfareRequestRecords::BACKUP_KEY,
                    WelfareRequestRecords::defaultSnapshot()
                );
                $firstHome = trim((string) ($snap['orphanage'][0]['Name'] ?? ''));
                foreach ($snap['user'] ?? [] as $uRow) {
                    if ((int) ($uRow['User_Id'] ?? 0) === $uid) {
                        if (! empty($uRow['Orphanage_Id'])) {
                            $orphId = (int) $uRow['Orphanage_Id'];
                        }
                        if (! empty($uRow['Orphanage_Name'])) {
                            $portalOrphanageName = trim((string) $uRow['Orphanage_Name']);
                            $assignedName = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $portalOrphanageName));
                        }
                        break;
                    }
                }
                if (! $orphId && ($portalAccount['default_view'] ?? '') === 'staff') {
                    $mysqlSnap = LocalBackupStore::read(
                        StaffVolunteerRecords::BACKUP_KEY,
                        StaffVolunteerRecords::defaultSnapshot()
                    );
                    foreach ($mysqlSnap['staff'] ?? [] as $sRow) {
                        if ((int) ($sRow['User_Id'] ?? 0) === $uid && ! empty($sRow['Orphanage_Id'])) {
                            $orphId = (int) $sRow['Orphanage_Id'];
                            break;
                        }
                    }
                }
                if ($orphId) {
                    $portalOrphanageId = (string) $orphId;
                    foreach ($snap['orphanage'] ?? [] as $hRow) {
                        if ((int) ($hRow['Orphanage_Id'] ?? 0) === $orphId) {
                            if (! empty($hRow['Name'])) {
                                $assignedName = $portalOrphanageName = trim((string) $hRow['Name']);
                            }
                            if (! empty($hRow['Address'])) {
                                $portalOrphanageAddress = trim((string) $hRow['Address']);
                            }
                            break;
                        }
                    }
                }
                if ($portalOrphanageName === '' && ! empty($portalAccount['affiliation']) && ! in_array($portalAccount['affiliation'], ['IOWRMS', 'Unassigned Orphanage'], true)) {
                    $portalOrphanageName = trim((string) $portalAccount['affiliation']);
                }
                if ($portalOrphanageAddress === '' && ! empty($portalAccount['address']) && $portalAccount['address'] !== 'Not set') {
                    $portalOrphanageAddress = trim((string) $portalAccount['address']);
                }
            } catch (\Throwable) {
            }
        }

        return compact(
            'portalAccount', 'isStaff', 'isDirector', 'allowedPortalView',
            'portalOrgName', 'portalOrgAddress', 'portalOrgPhone', 'portalOrgEmail',
            'portalOrphanageName', 'portalOrphanageId', 'portalOrphanageAddress',
        ) + [
            'staffAssignedOrphanage' => $assignedName,
            'staffWelfareOrphanage' => $assignedName ?: $firstHome,
            'receiptHeaderName' => $portalOrphanageName ?: $portalOrgName,
        ];
    }
}
