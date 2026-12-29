<?php

namespace App\Http\Controllers;

use App\Auth\SqlsrvUser;
use App\Services\DatabaseSecurityService;
use App\Services\PortalProfileService;
use App\Services\StaffResumes;
use App\Services\StaffVolunteerRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortalProfileController extends Controller
{
    public function show(Request $request, PortalProfileService $profiles): View
    {
        $requestedView = strtolower(trim((string) ($request->query('view') ?: $request->query('role') ?: '')));

        if (in_array($requestedView, ['director', 'staff', 'admin'], true)) {
            $resolvedView = $requestedView;
        } else {
            $resolvedView = $profiles->buildBasic($request->user())['default_view'];
        }

        $viewName = match ($resolvedView) {
            'director' => 'portal.director.profile',
            'staff' => 'portal.staff-profile',
            default => 'portal.profile',
        };

        return view($viewName, [
            'profile' => $profiles->buildFull($request->user(), $resolvedView),
        ]);
    }

    public function director(Request $request, PortalProfileService $profiles): View
    {
        return view('portal.director.profile', [
            'profile' => $profiles->buildFull($request->user(), 'director'),
        ]);
    }

    public function staff(Request $request, PortalProfileService $profiles): View
    {
        return view('portal.staff-profile', [
            'profile' => $profiles->buildFull($request->user(), 'staff'),
        ]);
    }

    public function update(Request $request, PortalProfileService $profiles): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof SqlsrvUser) {
            return response()->json(['message' => 'Please sign in to update your profile.'], 401);
        }

        $data = $request->validate([
            'fullname' => 'required|string|max:100',
            'username' => 'nullable|string|max:60',
            'email' => 'required|email|max:254',
            'affiliation' => 'nullable|string|max:180',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:300',
            'ward' => 'nullable|string|max:120',
            'position' => 'nullable|string|max:100',
        ]);

        try {
            $updated = $profiles->updateProfile($user, $data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        app(DatabaseSecurityService::class)->logAuditEvent(
            'dbo.User',
            'PROFILE_UPDATED',
            $user->email ?: (string) $user->getAuthIdentifier(),
            [
                'email' => strtolower(trim((string) $user->email)),
                'username' => $user->name,
                'role' => $user->role,
                'shift_status' => $data['shift_status'] ?? null,
            ],
            $request->ip()
        );

        return response()->json([
            'saved' => true,
            'profile' => $updated,
        ]);
    }

    public function updatePassword(Request $request, PortalProfileService $profiles): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof SqlsrvUser) {
            return response()->json(['message' => 'Please sign in to update your password.'], 401);
        }

        $data = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $profiles->updatePassword($user, $data['current_password'], $data['new_password']);

        app(DatabaseSecurityService::class)->logAuditEvent(
            'dbo.User',
            'PASSWORD_CHANGED',
            $user->email ?: (string) $user->getAuthIdentifier(),
            [
                'email' => strtolower(trim((string) $user->email)),
                'username' => $user->name,
                'role' => $user->role,
            ],
            $request->ip()
        );

        return response()->json([
            'saved' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    public function updateShift(Request $request, PortalProfileService $profiles): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof SqlsrvUser) {
            return response()->json(['message' => 'Please sign in to update shift status.'], 401);
        }

        $data = $request->validate([
            'shift_status' => 'nullable|string|in:On Duty,On Break,Handover',
            'shift_note' => 'nullable|string|max:1000',
        ]);

        $updated = $profiles->updateShift(
            $user,
            $data['shift_status'] ?? null,
            $data['shift_note'] ?? null
        );

        app(DatabaseSecurityService::class)->logAuditEvent(
            'dbo.User',
            'PROFILE_UPDATED',
            $user->email ?: (string) $user->getAuthIdentifier(),
            [
                'email' => strtolower(trim((string) $user->email)),
                'username' => $user->name,
                'role' => $user->role,
                'shift_status' => $data['shift_status'] ?? null,
            ],
            $request->ip()
        );

        return response()->json([
            'saved' => true,
            'profile' => $updated,
        ]);
    }

    public function uploadResume(
        Request $request,
        PortalProfileService $profiles,
        StaffVolunteerRecords $staffRecords,
        StaffResumes $resumes
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof SqlsrvUser) {
            return response()->json(['message' => 'Please sign in to upload your CV / Resume.'], 401);
        }

        $request->validate([
            'resume' => ['required', ...StaffResumes::RULES],
        ]);

        $conn = $staffRecords->db();
        $staffId = $profiles->resolveOrCreateStaffIdForUser($user);
        $stored = $resumes->store($request->file('resume'));

        try {
            $oldPath = $resumes->saveRecord($staffId, $user->id, $stored, $conn);
        } catch (\Throwable $error) {
            $resumes->discard($stored['path'] ?? null);
            throw $error;
        }

        if ($oldPath && $oldPath !== ($stored['path'] ?? null)) {
            $resumes->discard($oldPath);
        }

        try {
            $staffRecords->snapshot();
        } catch (\Throwable) {
        }

        return response()->json([
            'saved' => true,
            'resume' => $resumes->findForStaff($staffId, $conn),
        ]);
    }

    public function deleteResume(
        Request $request,
        PortalProfileService $profiles,
        StaffVolunteerRecords $staffRecords,
        StaffResumes $resumes
    ): JsonResponse {
        $user = $request->user();
        if (! $user instanceof SqlsrvUser) {
            return response()->json(['message' => 'Please sign in to manage your CV / Resume.'], 401);
        }

        $conn = $staffRecords->db();
        $staffId = $profiles->resolveOrCreateStaffIdForUser($user);
        $resumes->clearRecord($staffId, $conn);

        try {
            $staffRecords->snapshot();
        } catch (\Throwable) {
        }

        return response()->json(['deleted' => true]);
    }
}
