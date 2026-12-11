<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @env('local')
        <meta name="development-revision" content="{{ route('development.revision') }}">
    @endenv
    <title>@yield('title', 'Orphanage Management System') | HopeHaven</title>
    
    <!-- Google Fonts: Poppins & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    
    <!-- Font Awesome Icons 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <link rel="stylesheet" href="{{ asset('css/design-utilities.css') }}?v={{ substr(hash_file('sha256', public_path('css/design-utilities.css')), 0, 12) }}">
    <!-- Animate.css for entrance transitions -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/3.7.0/animate.min.css">
    
    <!-- Portal Stylesheet (Base / Shared Framework) -->
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal.css')), 0, 12) }}">
    
    <!-- Page-Specific Stylesheet Stack -->
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/portal/table-alignment.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/table-alignment.css')), 0, 12) }}">
    
    <link rel="stylesheet" href="{{ asset('css/care-workspace.css') }}?v={{ substr(hash_file('sha256', public_path('css/care-workspace.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal/staff-theme.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal/staff-theme.css')), 0, 12) }}">

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/hopehaven-studio.css') }}?v={{ substr(hash_file('sha256', public_path('css/hopehaven-studio.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/portal-refinement.css') }}?v={{ substr(hash_file('sha256', public_path('css/portal-refinement.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/floating-cards.css') }}?v={{ substr(hash_file('sha256', public_path('css/floating-cards.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('css/upload-button.css') }}?v={{ file_exists(public_path('css/upload-button.css')) ? substr(hash_file('sha256', public_path('css/upload-button.css')), 0, 12) : '1' }}">
    <link rel="stylesheet" href="{{ asset('css/download-button.css') }}?v={{ file_exists(public_path('css/download-button.css')) ? substr(hash_file('sha256', public_path('css/download-button.css')), 0, 12) : '1' }}">
    @include('partials.global-loader-head')
</head>
@php
    $isDirector = request()->routeIs('director.*') || request()->is('director*') || request('view') === 'director' || request('role') === 'director';
    $isStaff = !$isDirector && (request()->routeIs('dashboard.staff') || request()->routeIs('staff.*') || request()->routeIs('*.staff') || request('view') === 'staff' || request('role') === 'staff');
    $portalAccount = $portalAccount ?? app(\App\Services\PortalProfileService::class)->buildBasic(auth()->user(), $isDirector ? 'director' : ($isStaff ? 'staff' : 'admin'));
    $allowedPortalView = $portalAccount['is_authenticated'] ? $portalAccount['default_view'] : null;
    $portalOrgName = 'HopeHaven Orphanage';
    $portalOrgAddress = '';
    $portalOrgPhone = '';
    $portalOrgEmail = '';
    try {
        $orgRow = \Illuminate\Support\Facades\DB::connection('pgsql')->table('Organization')->orderBy('Organization_Id')->first();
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
    $portalOrphanageName = '';
    $portalOrphanageAddress = '';
    $portalOrphanageId = '';
    if (! empty($portalAccount['is_authenticated']) && ($isDirector || $isStaff || in_array($portalAccount['default_view'] ?? '', ['director', 'staff'], true))) {
        try {
            $uid = (int) ($portalAccount['user_id'] ?? 0);
            $orphId = null;
            $snap = \App\Services\LocalBackupStore::read(
                \App\Services\WelfareRequestRecords::BACKUP_KEY,
                \App\Services\WelfareRequestRecords::defaultSnapshot()
            );
            foreach ($snap['user'] ?? [] as $uRow) {
                if ((int) ($uRow['User_Id'] ?? 0) === $uid) {
                    if (! empty($uRow['Orphanage_Id'])) {
                        $orphId = (int) $uRow['Orphanage_Id'];
                    }
                    if (! empty($uRow['Orphanage_Name'])) {
                        $portalOrphanageName = trim((string) $uRow['Orphanage_Name']);
                    }
                    break;
                }
            }
            if (! $orphId && ($portalAccount['default_view'] ?? '') === 'staff') {
                $mysqlSnap = \App\Services\LocalBackupStore::read(
                    \App\Services\StaffVolunteerRecords::BACKUP_KEY,
                    \App\Services\StaffVolunteerRecords::defaultSnapshot()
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
                            $portalOrphanageName = trim((string) $hRow['Name']);
                        }
                        if (! empty($hRow['Address'])) {
                            $portalOrphanageAddress = trim((string) $hRow['Address']);
                        }
                        break;
                    }
                }
            }
            if ($portalOrphanageName === '' && ! empty($portalAccount['affiliation']) && ! in_array($portalAccount['affiliation'], ['HopeHaven Orphanage', 'Unassigned Orphanage'], true)) {
                $portalOrphanageName = trim((string) $portalAccount['affiliation']);
            }
            if ($portalOrphanageAddress === '' && ! empty($portalAccount['address']) && $portalAccount['address'] !== 'Not set') {
                $portalOrphanageAddress = trim((string) $portalAccount['address']);
            }
        } catch (\Throwable) {
        }
    }
@endphp
<body class="care-workspace {{ $isStaff || request()->routeIs('staff-volunteers', 'director.staff-volunteers', 'director.register-staff') ? 'care-staff' : '' }}" data-page="{{ request()->path() }}" data-sync="browser-local" data-portal-role="{{ $isDirector ? 'director' : ($isStaff ? 'staff' : 'admin') }}" data-portal-user-id="{{ $portalAccount['user_id'] ?? '' }}" data-portal-user-name="{{ $portalAccount['full_name'] }}" data-portal-user-username="{{ $portalAccount['username'] }}" data-portal-user-code="{{ $portalAccount['staff_code'] }}" data-portal-user-role="{{ $portalAccount['role_label'] }}" data-portal-user-email="{{ $portalAccount['email'] ?? '' }}" data-portal-user-phone="{{ ($portalAccount['phone'] ?? 'Not set') !== 'Not set' ? $portalAccount['phone'] : '' }}" data-portal-org-name="{{ $portalOrgName }}" data-portal-org-address="{{ $portalOrgAddress }}" data-portal-org-phone="{{ $portalOrgPhone }}" data-portal-org-email="{{ $portalOrgEmail }}" data-portal-orphanage-id="{{ $portalOrphanageId }}" data-portal-orphanage-name="{{ $portalOrphanageName }}" data-portal-orphanage-address="{{ $portalOrphanageAddress }}">
    @include('partials.global-loader')
    <div class="portal-wrapper tw:flex tw:min-h-screen">
        <!-- Sidebar Navigation -->
        <aside class="portal-sidebar" id="care-navigation" aria-label="Main navigation">
            <div>
                <div class="sidebar-brand">
                    <a href="{{ route('home') }}" class="brand-link" title="Return to Homepage">
                        <div class="brand-icon" style="{{ $isDirector ? 'background: #374d36;' : '' }}">
                            <i class="{{ $isDirector ? 'fas fa-crown' : 'fas fa-heart' }}"></i>
                        </div>
                        <div>
                            <div class="brand-name">HopeHaven<span>.</span></div>
                            <span class="brand-sub">{{ $isDirector ? 'Director Portal' : ($isStaff ? 'Caregiver Portal' : 'Management Portal') }}</span>
                        </div>
                    </a>
                </div>

                <div class="sidebar-nav">
                    @if($isDirector)
                        <div class="nav-section-title">Director Overview</div>

                        <a href="{{ route('director.dashboard') }}" class="nav-item {{ request()->routeIs('director.dashboard*') ? 'active' : '' }}">
                            <i class="fas fa-chart-line"></i>
                            <span>Director Dashboard</span>
                        </a>

                        <a href="{{ route('director.inventory-requests') }}" class="nav-item {{ request()->routeIs('director.inventory-requests*') ? 'active' : '' }}">
                            <i class="fas fa-boxes-packing"></i>
                            <span>Inventory & Supplies</span>
                        </a>

                        <a href="{{ route('director.welfare-requests') }}" class="nav-item {{ request()->routeIs('director.welfare-requests*') ? 'active' : '' }}">
                            <i class="fas fa-hand-holding-heart"></i>
                            <span>Staff Support Requests</span>
                        </a>

                        <a href="{{ route('director.medical-records') }}" class="nav-item {{ request()->routeIs('director.medical-records*') ? 'active' : '' }}">
                            <i class="fas fa-heartbeat"></i>
                            <span>Children’s Medical Records</span>
                        </a>

                        <a href="{{ route('director.children-education') }}" class="nav-item {{ request()->routeIs('director.children-education*') ? 'active' : '' }}">
                            <i class="fas fa-user-graduate"></i>
                            <span>Children’s Education</span>
                        </a>

                        <div class="nav-section-title" style="margin-top: 16px;">Orphanage Management</div>

                        <a href="{{ route('director.staff-volunteers') }}" class="nav-item {{ request()->routeIs('director.staff-volunteers*') ? 'active' : '' }}">
                            <i class="fas fa-users-cog"></i>
                            <span>Staff & Volunteers</span>
                        </a>

                        <a href="{{ route('director.donations') }}" class="nav-item {{ request()->routeIs('director.donations*') ? 'active' : '' }}">
                            <i class="fas fa-hand-holding-usd"></i>
                            <span>Donations & Grants</span>
                        </a>

                        <div class="nav-section-title" style="margin-top: 16px;">Access & Security</div>

                        <a href="{{ route('director.profile') }}" class="nav-item {{ request()->routeIs('director.profile*') ? 'active' : '' }}">
                            <i class="fas fa-circle-user" aria-hidden="true"></i>
                            <span>My Profile</span>
                        </a>

                        <a href="{{ route('director.register-staff') }}" class="nav-item {{ request()->routeIs('director.register-staff*') ? 'active' : '' }}">
                            <i class="fas fa-user-plus"></i>
                            <span>Register Staff</span>
                        </a>
                    @else
                        <div class="nav-section-title">Orphanage Operations</div>

                        <a href="{{ $isStaff ? route('child-welfare', ['view' => 'staff']) : route('child-welfare') }}" class="nav-item {{ request()->routeIs('child-welfare*') ? 'active' : '' }}">
                            <i class="fas fa-graduation-cap"></i>
                            <span>Child Care & Education</span>
                        </a>

                        @if($isStaff)
                        <a href="{{ route('staff.inventory') }}" class="nav-item {{ request()->routeIs('staff.inventory*', 'inventory.staff') ? 'active' : '' }}">
                            <i class="fas fa-boxes"></i><span>Inventory & Supplies</span>
                        </a>
                        @endif

                        <a href="{{ $isStaff ? route('staff.welfare-requests') : route('welfare-requests') }}" class="nav-item {{ request()->routeIs('welfare-requests*') || request()->routeIs('staff.welfare-requests*') ? 'active' : '' }}">
                            <i class="{{ $isStaff ? 'fas fa-hand-holding-heart' : 'fas fa-clipboard-check' }}"></i>
                            <span>{{ $isStaff ? 'Staff Support Requests' : 'Welfare Approvals & Review' }}</span>
                        </a>

                        <a href="{{ $isStaff ? route('staff.staff-volunteers') : route('staff-volunteers') }}" class="nav-item {{ request()->routeIs('staff-volunteers*') || request()->routeIs('staff.staff-volunteers*') || request()->routeIs('staff.volunteers*') ? 'active' : '' }}">
                            <i class="fas fa-users-cog"></i>
                            <span>{{ $isStaff ? 'Work Schedules & Volunteers' : 'Staff & Volunteers' }}</span>
                        </a>

                        <a href="{{ $isStaff ? route('staff.donations') : route('donations') }}" class="nav-item {{ request()->routeIs('donations*') || request()->routeIs('staff.donations*') ? 'active' : '' }}">
                            <i class="fas fa-hand-holding-usd"></i>
                            <span>{{ $isStaff ? 'Staff Donations' : 'Donations & Contributions' }}</span>
                        </a>

                        <a href="{{ $isStaff ? route('staff.events') : route('events') }}" class="nav-item {{ request()->routeIs('staff.events*') || request()->routeIs('events*') ? 'active' : '' }}">
                            <i class="fas fa-calendar-plus"></i>
                            <span>{{ $isStaff ? 'Campus Events' : 'Events & Homepage' }}</span>
                        </a>

                        <div class="nav-section-title" style="margin-top: 16px;">Access & Security</div>

                        <a href="{{ $isStaff ? route('staff.profile') : route('profile') }}" class="nav-item {{ request()->routeIs('profile*') || request()->routeIs('staff.profile*') ? 'active' : '' }}">
                            <i class="fas fa-circle-user" aria-hidden="true"></i>
                            <span>My Profile</span>
                        </a>
                        
                        @if(!$isStaff)
                        <a href="{{ route('register.admin') }}" class="nav-item {{ request()->routeIs('register.admin') ? 'active' : '' }}">
                            <i class="fas fa-user-shield"></i>
                            <span>Register Admin</span>
                        </a>
                        <a href="{{ route('register.director') }}" class="nav-item {{ request()->routeIs('register.director') ? 'active' : '' }}">
                            <i class="fas fa-crown"></i>
                            <span>Register Director</span>
                        </a>
                        @endif
                    @endif
                </div>
            </div>

            <div class="sidebar-footer">
                <a href="{{ $isDirector ? route('director.profile') : ($isStaff ? route('staff.profile') : route('profile')) }}" class="user-profile-badge" style="text-decoration: none; color: inherit; display: flex; width: 100%; transition: opacity 0.2s;" title="View Profile & Credentials">
                    <div class="user-avatar" style="{{ $isDirector ? 'background: #3f4e63;' : ($isStaff ? 'background: #2f6145;' : '') }}">
                        {{ $portalAccount['initials'] }}
                    </div>
                    <div>
                        <div class="user-meta-name">{{ $portalAccount['full_name'] }}</div>
                        <div class="user-meta-role">{{ $portalAccount['role_label'] }}</div>
                    </div>
                </a>
                @auth
                    <form method="POST" action="{{ route('logout') }}" style="margin-top: 10px; width: 100%;">
                        @csrf
                        <button type="submit" class="nav-item" style="width: 100%; background: transparent; border: 1px solid #d5dec8; cursor: pointer; justify-content: center;">
                            <i class="fas fa-right-from-bracket" aria-hidden="true"></i>
                            <span>Log out</span>
                        </button>
                    </form>
                @endauth
            </div>
        </aside>

        <!-- Main Workspace -->
        <main class="portal-main">
            <!-- Topbar Header -->
            <header class="portal-topbar">
                <div class="topbar-left">
                    <!-- From Uiverse.io by tarantino421 - https://uiverse.io/tarantino421/evil-squid-86
                         MIT License, Copyright (c) tarantino421 (Kostya) -->
                    <label class="sidebar-toggle-btn" id="mobile_sidebar_toggle" for="sidebar_burger_toggle" title="Toggle sidebar navigation">
                        <span class="sidebar-burger">
                            <input type="checkbox" id="sidebar_burger_toggle" class="sidebar-burger-input" aria-label="Toggle sidebar navigation" aria-controls="care-navigation" aria-expanded="true">
                            <span></span>
                            <span></span>
                            <span></span>
                        </span>
                    </label>
                    <div class="breadcrumb-tag">
                        <a href="{{ $isDirector ? route('director.dashboard') : ($isStaff ? route('dashboard.staff') : route('dashboard')) }}">
                            <i class="fas fa-home"></i> {{ $isDirector ? 'Director Portal' : ($isStaff ? 'Staff Portal' : 'Admin Portal') }}
                        </a>
                        <span>/</span>
                        <span class="active">@yield('breadcrumb', 'Dashboard')</span>
                    </div>
                </div>

                <div class="topbar-right">
                    <button type="button" class="studio-jump-trigger" aria-label="Quick jump to a workspace page" title="Quick jump (Ctrl or Command + K)" aria-haspopup="dialog" aria-controls="studio-jump"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><span>Quick jump</span><kbd>Ctrl K</kbd></button>
                    <span class="care-sync-status" title="Updates appear automatically across open tabs in this browser"><span aria-hidden="true"></span> Live updates</span>
                    <!-- Dashboard Role Switcher Pill -->
                    <div class="dashboard-view-switcher" style="margin-right: 6px;">
                        @if($allowedPortalView === null || $allowedPortalView === 'director')
                            <a href="{{ route('director.dashboard') }}" class="{{ $allowedPortalView === 'director' || $isDirector ? 'active director-mode' : '' }}" title="Director Portal">
                                <i class="fas fa-crown"></i> Director View
                            </a>
                        @endif
                        @if($allowedPortalView === null || $allowedPortalView === 'admin')
                            <a href="{{ route('dashboard') }}" class="{{ $allowedPortalView === 'admin' || (!$isDirector && !$isStaff) ? 'active admin-mode' : '' }}" title="Admin Dashboard">
                                <i class="fas fa-shield-alt"></i> Admin View
                            </a>
                        @endif
                        @if($allowedPortalView === null || $allowedPortalView === 'staff')
                            <a href="{{ route('dashboard.staff') }}" class="{{ $allowedPortalView === 'staff' || $isStaff ? 'active staff-mode' : '' }}" title="Caregiver & Daily Operations Dashboard">
                                <i class="fas fa-user-clock"></i> Staff View
                            </a>
                        @endif
                    </div>

                    <!-- Notification Bell & Dropdown -->
                    <div class="topbar-notifications-wrap">
                        <button class="topbar-bell-btn" id="topbar_bell_toggle" onclick="toggleNotificationsDropdown(event)" title="Duty & Orphanage Notifications">
                            <i class="far fa-bell"></i>
                            <span class="bell-badge" id="topbar_bell_count" style="display: none;">0</span>
                        </button>

                        <div class="notifications-dropdown" id="notifications_dropdown">
                            <div class="notif-dropdown-head">
                                <div class="notif-head-title">
                                    <i class="fas fa-bell" style="color: var(--primary);"></i>
                                    <span>Duty Notifications</span>
                                    <span class="badge" style="background: #f1f5f9; font-size: 11px; padding: 2px 7px;" id="dropdown_unread_badge">0 New</span>
                                </div>
                                <button class="notif-head-btn" onclick="markAllNotificationsRead(event)">Mark Read</button>
                            </div>

                            <div class="notif-dropdown-list" id="dropdown_notif_list">
                                <div style="padding: 20px 16px; text-align: center; color: #64748b; font-size: 12.5px;">No notifications yet.</div>
                            </div>

                            <div class="notif-dropdown-footer">
                                <a href="{{ $isDirector ? route('director.staff-volunteers') : ($isStaff ? route('dashboard.staff') : route('staff-volunteers')) }}" class="notif-footer-link">
                                    View Staff Duty Schedule &rarr;
                                </a>
                            </div>
                        </div>
                    </div>

                    @if($isDirector)
                        <a href="{{ route('director.profile') }}" class="topbar-user-link {{ request()->routeIs('director.profile*') ? 'active' : '' }}" title="Director Profile">
                            <span class="topbar-avatar" style="background: #3f4e63;">{{ $portalAccount['initials'] }}</span>
                            <span class="topbar-username">{{ $portalAccount['username'] }}</span>
                            <span class="topbar-role-badge" style="background: #edf0f4; color: #3f4e63; border-color: #d6dde6;">{{ $portalAccount['short_role'] }}</span>
                        </a>
                    @elseif($isStaff)
                        <a href="{{ route('staff.profile') }}" class="topbar-user-link {{ request()->routeIs('profile*') || request()->routeIs('staff.profile*') ? 'active' : '' }}" title="My Staff Profile & Duty Status">
                            <span class="topbar-avatar" style="background: #2f6145;">{{ $portalAccount['initials'] }}</span>
                            <span class="topbar-username">{{ $portalAccount['username'] }}</span>
                            <span class="topbar-role-badge" style="background: #eaf2ec; color: #2f6145; border-color: #cee0d3;">{{ $portalAccount['short_role'] }}</span>
                        </a>
                    @else
                        <a href="{{ route('profile') }}" class="topbar-user-link {{ request()->routeIs('profile*') || request()->routeIs('staff.profile*') ? 'active' : '' }}" title="My Profile & Security">
                            <span class="topbar-avatar">{{ $portalAccount['initials'] }}</span>
                            <span class="topbar-username">{{ $portalAccount['username'] }}</span>
                            <span class="topbar-role-badge">{{ $portalAccount['short_role'] }}</span>
                        </a>
                    @endif
                </div>
            </header>

            <!-- Page Content -->
            <div class="portal-content">
                @yield('content')
                @unless ($__env->hasSection('hide-workspace-footer'))
                    <footer class="care-workspace-footer"><span>HopeHaven</span></footer>
                @endunless
            </div>
        </main>
    </div>

    <!-- Global Toast Element -->
    <div id="portal_toast"></div>

    <!-- Portal Scripts -->
    <script src="{{ asset('js/portal/live-sync.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/live-sync.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/child-photo-upload.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/child-photo-upload.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/child-welfare.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/child-welfare.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/database.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/database.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/mysql-staff-volunteer.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/mysql-staff-volunteer.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/mariadb-donations.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/mariadb-donations.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/welfare-store.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/welfare-store.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/sqlsrv-welfare.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/sqlsrv-welfare.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/inventory-store.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/inventory-store.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/pgsql-inventory.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/pgsql-inventory.js')), 0, 12) }}"></script>
    @stack('scripts')
    <script src="{{ asset('js/portal/form-controls.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/form-controls.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/registry-sync.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/registry-sync.js')), 0, 12) }}"></script>
    <script src="{{ asset('js/portal/duty-sync.js') }}?v={{ substr(hash_file('sha256', public_path('js/portal/duty-sync.js')), 0, 12) }}"></script>
    @env('local')
        <script src="{{ asset('js/development-refresh.js') }}?v={{ substr(hash_file('sha256', public_path('js/development-refresh.js')), 0, 12) }}"></script>
    @endenv
    <dialog id="studio-jump" class="studio-jump-dialog" aria-labelledby="studio-jump-title">
        <div class="studio-jump-head"><div><span class="studio-eyebrow">YOUR WORKSPACE, A LITTLE FASTER</span><h2 id="studio-jump-title">Where to next?</h2></div><button type="button" data-close-jump aria-label="Close quick jump">&times;</button></div>
        <label class="studio-jump-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="studio-jump-query" placeholder="Search pages…" autocomplete="off" aria-label="Search workspace pages"></label>
        <nav id="studio-jump-results" aria-label="Matching workspace pages"></nav>
        <p class="studio-jump-empty" hidden>No pages match. Try a different word.</p>
        <div class="studio-jump-foot">Find your next task. <kbd>Esc</kbd> to close.</div>
    </dialog>
    <script src="{{ asset('js/hopehaven-studio.js') }}?v={{ substr(hash_file('sha256', public_path('js/hopehaven-studio.js')), 0, 12) }}" defer></script>
</body>
</html>
