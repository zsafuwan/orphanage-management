<?php

namespace App\Http\Controllers;

use App\Services\LocalBackupStore;
use App\Services\OrphanageDirectory;
use App\Services\StaffResumes;
use App\Services\StaffVolunteerRecords;
use Illuminate\Http\Request;

class StaffVolunteerRecordController extends Controller
{
    public function snapshot(StaffVolunteerRecords $records)
    {
        return response()->json($records->snapshot())->header('Cache-Control', 'no-store');
    }

    public function resume(Request $request, int $staff, StaffVolunteerRecords $records, StaffResumes $resumes)
    {
        $conn = null;
        try {
            $conn = $records->db();
        } catch (\Throwable) {
        }

        $record = $resumes->findForStaff($staff, $conn);
        abort_unless($record !== null, 404);

        return $resumes->streamResponse($record, $request->boolean('download'));
    }

    public function personnel(Request $request, StaffVolunteerRecords $records)
    {
        $data = $request->validate([
            'type' => 'nullable|string|in:staff,volunteer,Permanent Staff,Active Volunteer',
            'Staff_Id' => 'nullable|integer|min:1',
            'Volunteer_Id' => 'nullable|integer|min:1',
            'Name' => 'required|string|max:100',
            'Position' => 'nullable|string|max:50',
            'Department' => 'nullable|string|max:50',
            'Contact_Number' => 'nullable|string|max:20',
            'Email' => 'nullable|email|max:100',
            'Orphanage_Id' => 'nullable|integer|min:1',
            'User_Id' => 'nullable|integer|min:1',
            'Duty_name' => 'nullable|string|max:100',
            'Qualification_name' => 'nullable|string|max:100',
            'Year_Obtained' => 'nullable|digits:4',
            'Training_Name' => 'nullable|string|max:120',
            'Trainer_Name' => 'nullable|string|max:100',
            'Event_Id' => 'nullable|integer|min:1',
        ]);

        $isVolunteer = in_array($data['type'] ?? 'staff', ['volunteer', 'Active Volunteer'], true);
        if (! $isVolunteer && isset($data['Orphanage_Id'])) {
            app(OrphanageDirectory::class)->resolveIdOrName($data['Orphanage_Id']);
        }

        try {
            return $records->db()->transaction(function () use ($records, $data, $isVolunteer) {
                if ($isVolunteer) {
                    $volunteerId = $records->findOrCreateVolunteer(
                        $data['Name'],
                        $data['Email'] ?? null,
                        $data['Contact_Number'] ?? null
                    );

                    if (! empty($data['Training_Name'])) {
                        $trainingId = $records->findOrCreateTraining($data['Training_Name'], null, $data['Trainer_Name'] ?? null);
                        $records->recordTraining($trainingId, null, $volunteerId);
                    }

                    if (! empty($data['Event_Id'])) {
                        $eventExists = $records->db()->table('event')->where('Event_ID', $data['Event_Id'])->exists();
                        if ($eventExists) {
                            $regExists = $records->db()->table('event_registration')
                                ->where('Event_Id', $data['Event_Id'])
                                ->where('Volunteer_Id', $volunteerId)
                                ->exists();
                            if (! $regExists) {
                                $records->db()->table('event_registration')->insert([
                                    'Event_Id' => $data['Event_Id'],
                                    'Volunteer_Id' => $volunteerId,
                                    'Registered_At' => now()->toDateTimeString(),
                                    'Status' => 'Registered',
                                ]);
                            }
                        }
                    }

                    $row = $records->db()->table('volunteer')->where('Volunteer_Id', $volunteerId)->first();
                    $records->snapshot();

                    return response()->json(['type' => 'volunteer', 'record' => $row]);
                }

                $position = $data['Position'] ?? null;
                if (! $position && ! empty($data['Department'])) {
                    $position = $data['Department'];
                } elseif ($position && ! empty($data['Department']) && ! str_contains($position, $data['Department'])) {
                    $position = mb_substr($position.' · '.$data['Department'], 0, 50);
                }

                $orphanageId = isset($data['Orphanage_Id']) ? (int) $data['Orphanage_Id'] : null;
                $userId = isset($data['User_Id']) ? (int) $data['User_Id'] : null;

                if (! empty($data['Staff_Id']) && $records->db()->table('staff')->where('Staff_Id', $data['Staff_Id'])->exists()) {
                    $staffId = (int) $data['Staff_Id'];
                    $updates = ['Name' => mb_substr(trim($data['Name']), 0, 100)];
                    if ($position) {
                        $updates['Position'] = mb_substr(trim($position), 0, 50);
                    }
                    if (! empty($data['Contact_Number'])) {
                        $updates['Contact_Number'] = mb_substr(trim($data['Contact_Number']), 0, 20);
                    }
                    if ($orphanageId !== null) {
                        $updates['Orphanage_Id'] = $orphanageId;
                    }
                    if ($userId !== null) {
                        $updates['User_Id'] = $userId;
                    }
                    $records->db()->table('staff')->where('Staff_Id', $staffId)->update($updates);
                } else {
                    $staffId = $records->findOrCreateStaff(
                        $data['Name'],
                        $position ?: 'Caregiver Staff',
                        $data['Contact_Number'] ?? null,
                        $orphanageId,
                        $userId
                    );
                }

                if (! empty($data['Duty_name'])) {
                    $dutyId = $records->findOrCreateDuty($data['Duty_name']);
                    $records->assignDuty($staffId, $dutyId, now()->toDateString());
                }

                if (! empty($data['Qualification_name'])) {
                    $qualId = $records->findOrCreateQualification($data['Qualification_name']);
                    $records->attachStaffQualification($staffId, $qualId, isset($data['Year_Obtained']) ? (int) $data['Year_Obtained'] : null);
                }

                if (! empty($data['Training_Name'])) {
                    $trainingId = $records->findOrCreateTraining($data['Training_Name'], null, $data['Trainer_Name'] ?? null);
                    $records->recordTraining($trainingId, $staffId, null);
                }

                $row = $records->db()->table('staff')->where('Staff_Id', $staffId)->first();
                $records->snapshot();

                return response()->json(['type' => 'staff', 'record' => $row]);
            });
        } catch (\Throwable $e) {
            $defaults = StaffVolunteerRecords::defaultSnapshot();
            $key = StaffVolunteerRecords::BACKUP_KEY;
            if ($isVolunteer) {
                $row = LocalBackupStore::upsert($key, 'volunteer', 'Volunteer_Id', [
                    'Name' => mb_substr(trim($data['Name']), 0, 100),
                    'Contact_Number' => $data['Contact_Number'] ?? null,
                    'Email' => $data['Email'] ?? null,
                ], isset($data['Volunteer_Id']) ? (int) $data['Volunteer_Id'] : null, $defaults);

                return response()->json(['type' => 'volunteer', 'record' => $row, 'backup_failover' => true]);
            }

            $position = $data['Position'] ?? ($data['Department'] ?? 'Caregiver Staff');
            $orphanageId = $data['Orphanage_Id'] ?? null;
            $userId = isset($data['User_Id']) ? (int) $data['User_Id'] : null;
            $row = LocalBackupStore::upsert($key, 'staff', 'Staff_Id', [
                'Name' => mb_substr(trim($data['Name']), 0, 100),
                'Position' => mb_substr(trim($position), 0, 50),
                'Contact_Number' => $data['Contact_Number'] ?? null,
                'Orphanage_Id' => $orphanageId,
                'User_Id' => $userId,
            ], isset($data['Staff_Id']) ? (int) $data['Staff_Id'] : null, $defaults);

            if (! empty($data['Duty_name']) && ! empty($row['Staff_Id'])) {
                $dutyRow = LocalBackupStore::findOrCreateBy($key, 'duty', 'Duty_Id', 'Duty_name', $data['Duty_name'], [
                    'Duty_name' => mb_substr(trim($data['Duty_name']), 0, 100),
                ], $defaults);
                if (! empty($dutyRow['Duty_Id'])) {
                    LocalBackupStore::upsert($key, 'duty-assignment', null, [
                        'Staff_Id' => (int) $row['Staff_Id'],
                        'Duty_Id' => (int) $dutyRow['Duty_Id'],
                        'Assignment_date' => now()->toDateString(),
                    ], null, $defaults);
                }
            }

            return response()->json(['type' => 'staff', 'record' => $row, 'backup_failover' => true]);
        }
    }

    public function shift(Request $request, StaffVolunteerRecords $records)
    {
        $data = $request->validate([
            'Duty_name' => 'required|string|max:100',
            'Staff_Id' => 'nullable|integer|min:1',
            'Staff_Name' => 'nullable|string|max:100',
            'Volunteer_Id' => 'nullable|integer|min:1',
            'Volunteer_Name' => 'nullable|string|max:100',
            'Assignment_date' => 'nullable|date_format:Y-m-d',
            'Location' => 'nullable|string|max:150',
        ]);

        $date = $data['Assignment_date'] ?? now()->toDateString();
        try {
            return $records->db()->transaction(function () use ($records, $data, $date) {
                if (! empty($data['Volunteer_Id']) || ! empty($data['Volunteer_Name'])) {
                    $volunteerId = ! empty($data['Volunteer_Id']) && $records->db()->table('volunteer')->where('Volunteer_Id', $data['Volunteer_Id'])->exists()
                        ? (int) $data['Volunteer_Id']
                        : $records->findOrCreateVolunteer($data['Volunteer_Name'] ?? 'Volunteer');
                    $eventId = $records->findOrCreateEvent($data['Duty_name'], 'Volunteer Shift', $data['Location'] ?? 'HopeHaven Campus', $date, 'Scheduled');
                    $records->registerVolunteerForEvent($eventId, $volunteerId, 'Scheduled');
                    $records->snapshot();

                    return response()->json([
                        'saved' => true,
                        'Volunteer_Id' => $volunteerId,
                        'Event_ID' => $eventId,
                        'Assignment_date' => $date,
                    ]);
                }

                $staffId = null;
                if (! empty($data['Staff_Id']) && $records->db()->table('staff')->where('Staff_Id', $data['Staff_Id'])->exists()) {
                    $staffId = (int) $data['Staff_Id'];
                } elseif (! empty($data['Staff_Name'])) {
                    $staffId = $records->findOrCreateStaff($data['Staff_Name']);
                } else {
                    $firstStaff = $records->db()->table('staff')->orderBy('Staff_Id')->first();
                    $staffId = $firstStaff ? (int) $firstStaff->Staff_Id : $records->findOrCreateStaff('Nurse Mary Jenkins', 'Senior Caregiver');
                }

                $dutyId = $records->findOrCreateDuty($data['Duty_name']);
                $records->assignDuty($staffId, $dutyId, $date);
                $records->snapshot();

                return response()->json([
                    'saved' => true,
                    'Staff_Id' => $staffId,
                    'Duty_Id' => $dutyId,
                    'Assignment_date' => $date,
                ]);
            });
        } catch (\Throwable $e) {
            $defaults = StaffVolunteerRecords::defaultSnapshot();
            $key = StaffVolunteerRecords::BACKUP_KEY;
            $duty = LocalBackupStore::upsert($key, 'duty', 'Duty_Id', ['Duty_name' => mb_substr(trim($data['Duty_name']), 0, 100)], null, $defaults);
            $staffId = isset($data['Staff_Id']) ? (int) $data['Staff_Id'] : 1;
            LocalBackupStore::upsert($key, 'duty-assignment', null, [
                'Staff_Id' => $staffId,
                'Duty_Id' => (int) $duty['Duty_Id'],
                'Assignment_date' => $date,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'Staff_Id' => $staffId,
                'Duty_Id' => (int) $duty['Duty_Id'],
                'Assignment_date' => $date,
                'backup_failover' => true,
            ]);
        }
    }

    public function attendance(Request $request, StaffVolunteerRecords $records)
    {
        $data = $request->validate([
            'Volunteer_Id' => 'nullable|integer|min:1',
            'Volunteer_Name' => 'nullable|string|max:100',
            'Activity' => 'required|string|max:120',
            'Attendance_Date' => 'nullable|date_format:Y-m-d',
            'Event_Id' => 'nullable|integer|min:1',
            'Event_Title' => 'nullable|string|max:120',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $volunteerId = null;
                if (! empty($data['Volunteer_Id']) && $records->db()->table('volunteer')->where('Volunteer_Id', $data['Volunteer_Id'])->exists()) {
                    $volunteerId = (int) $data['Volunteer_Id'];
                } elseif (! empty($data['Volunteer_Name'])) {
                    $volunteerId = $records->findOrCreateVolunteer($data['Volunteer_Name']);
                } else {
                    $firstVol = $records->db()->table('volunteer')->orderBy('Volunteer_Id')->first();
                    $volunteerId = $firstVol ? (int) $firstVol->Volunteer_Id : $records->findOrCreateVolunteer('Elena Rostova');
                }

                $eventId = null;
                if (! empty($data['Event_Id']) && $records->db()->table('event')->where('Event_ID', $data['Event_Id'])->exists()) {
                    $eventId = (int) $data['Event_Id'];
                } elseif (! empty($data['Event_Title'])) {
                    $eventId = $records->findOrCreateEvent($data['Event_Title'], 'Volunteer Program', 'HopeHaven Campus', $data['Attendance_Date'] ?? now()->toDateString(), 'Active');
                }

                if ($eventId) {
                    $records->registerVolunteerForEvent($eventId, $volunteerId, 'Attended');
                }

                $attendanceId = $records->db()->table('volunteer_attendance')->insertGetId([
                    'Volunteer_Id' => $volunteerId,
                    'Activity' => mb_substr(trim($data['Activity']), 0, 120),
                    'Attendance_Date' => $data['Attendance_Date'] ?? now()->toDateString(),
                    'Event_Id' => $eventId,
                ], 'Attendance_Id');

                $row = $records->db()->table('volunteer_attendance')->where('Attendance_Id', $attendanceId)->first();
                $records->snapshot();

                return response()->json(['record' => $row]);
            });
        } catch (\Throwable $e) {
            $defaults = StaffVolunteerRecords::defaultSnapshot();
            $key = StaffVolunteerRecords::BACKUP_KEY;
            $row = LocalBackupStore::upsert($key, 'volunteer-attendance', 'Attendance_Id', [
                'Volunteer_Id' => isset($data['Volunteer_Id']) ? (int) $data['Volunteer_Id'] : 1,
                'Activity' => mb_substr(trim($data['Activity']), 0, 120),
                'Attendance_Date' => $data['Attendance_Date'] ?? now()->toDateString(),
                'Event_Id' => isset($data['Event_Id']) ? (int) $data['Event_Id'] : null,
            ], null, $defaults);

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    public function credential(Request $request, StaffVolunteerRecords $records)
    {
        $data = $request->validate([
            'Staff_Id' => 'nullable|integer|min:1',
            'Staff_Name' => 'nullable|string|max:100',
            'Volunteer_Id' => 'nullable|integer|min:1',
            'Volunteer_Name' => 'nullable|string|max:100',
            'Qualification_name' => 'nullable|string|max:100',
            'Year_Obtained' => 'nullable|digits:4',
            'Training_Name' => 'nullable|string|max:120',
            'Training_Date' => 'nullable|date_format:Y-m-d',
            'Trainer_Name' => 'nullable|string|max:100',
            'Completion_Date' => 'nullable|date_format:Y-m-d',
            'Status' => 'nullable|string|max:30',
        ]);

        return $records->db()->transaction(function () use ($records, $data) {
            $staffId = null;
            $volunteerId = null;

            if (! empty($data['Staff_Id']) && $records->db()->table('staff')->where('Staff_Id', $data['Staff_Id'])->exists()) {
                $staffId = (int) $data['Staff_Id'];
            } elseif (! empty($data['Staff_Name'])) {
                $staffId = $records->findOrCreateStaff($data['Staff_Name']);
            }

            if (! empty($data['Volunteer_Id']) && $records->db()->table('volunteer')->where('Volunteer_Id', $data['Volunteer_Id'])->exists()) {
                $volunteerId = (int) $data['Volunteer_Id'];
            } elseif (! empty($data['Volunteer_Name'])) {
                $volunteerId = $records->findOrCreateVolunteer($data['Volunteer_Name']);
            }

            if (! $staffId && ! $volunteerId) {
                $firstStaff = $records->db()->table('staff')->orderBy('Staff_Id')->first();
                $staffId = $firstStaff ? (int) $firstStaff->Staff_Id : $records->findOrCreateStaff('Nurse Mary Jenkins', 'Senior Caregiver');
            }

            $result = [];

            if (! empty($data['Qualification_name']) && $staffId) {
                $qualId = $records->findOrCreateQualification($data['Qualification_name']);
                $sqId = $records->attachStaffQualification(
                    $staffId,
                    $qualId,
                    isset($data['Year_Obtained']) ? (int) $data['Year_Obtained'] : (int) now()->format('Y')
                );
                $result['staff_qualification_id'] = $sqId;
            }

            if (! empty($data['Training_Name'])) {
                $trainingId = $records->findOrCreateTraining(
                    $data['Training_Name'],
                    $data['Training_Date'] ?? now()->toDateString(),
                    $data['Trainer_Name'] ?? 'HopeHaven Compliance Board'
                );
                $trId = $records->recordTraining(
                    $trainingId,
                    $staffId,
                    $volunteerId,
                    $data['Completion_Date'] ?? now()->toDateString(),
                    $data['Status'] ?? 'Completed'
                );
                $result['training_record_id'] = $trId;
            }

            return response()->json(['saved' => true, ...$result]);
        });
    }

    public function event(Request $request, StaffVolunteerRecords $records)
    {
        $isEditing = ! empty($request->input('Event_ID'));
        $data = $request->validate([
            'Event_ID' => 'nullable|integer|min:1',
            'Title' => 'required|string|max:120',
            'Description' => 'nullable|string',
            'Event_Type' => 'nullable|string|max:50',
            'Location' => 'nullable|string|max:150',
            'Start_At' => $isEditing ? 'nullable|date' : 'nullable|date|after_or_equal:now',
            'End_At' => 'nullable|date',
            'Capacity' => 'nullable|integer|min:1',
            'Status' => 'nullable|string|max:30',
            'User_Id' => 'nullable|integer|min:1',
            'Orphanage_ID' => 'nullable|integer|min:1',
            'Staff_Id' => 'nullable|integer|min:1',
            'Staff_Name' => 'nullable|string|max:100',
            'Volunteer_Id' => 'nullable|integer|min:1',
            'Volunteer_Name' => 'nullable|string|max:100',
            'Image_Data' => 'nullable|string',
            'Image_Url' => 'nullable|string|max:255',
        ]);

        if (isset($data['Orphanage_ID'])) {
            app(OrphanageDirectory::class)->resolveIdOrName($data['Orphanage_ID']);
        }
        $imageUrl = $data['Image_Url'] ?? null;
        if (! empty($data['Image_Data']) && preg_match('/^data:image\/(jpeg|jpg|png|webp|gif);base64,(.+)$/i', $data['Image_Data'], $matches)) {
            $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
            $binary = base64_decode($matches[2], true);
            if ($binary !== false) {
                $dir = public_path('uploads/events');
                if (! is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $filename = 'event_'.date('Ymd_His').'_'.bin2hex(random_bytes(4)).'.'.$ext;
                @file_put_contents($dir.DIRECTORY_SEPARATOR.$filename, $binary);
                $imageUrl = '/uploads/events/'.$filename;
            }
        }

        $cleanDescription = trim((string) ($data['Description'] ?? ''));
        if ($imageUrl) {
            $cleanDescription = trim(preg_replace('/\s*\[IMAGE:[^\]]+\]/', '', $cleanDescription));
            $cleanDescription = ($cleanDescription !== '' ? $cleanDescription.' ' : '').'[IMAGE:'.$imageUrl.']';
        }
        $data['Description'] = $cleanDescription !== '' ? $cleanDescription : null;

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $payload = [
                    'Title' => mb_substr(trim($data['Title']), 0, 120),
                    'Description' => $data['Description'] ?? null,
                    'Event_Type' => $data['Event_Type'] ?? 'Community Care',
                    'Location' => $data['Location'] ?? 'HopeHaven Main Campus',
                    'Start_At' => ! empty($data['Start_At']) ? date('Y-m-d H:i:s', strtotime($data['Start_At'])) : now()->addDays(7)->toDateTimeString(),
                    'End_At' => ! empty($data['End_At']) ? date('Y-m-d H:i:s', strtotime($data['End_At'])) : null,
                    'Capacity' => $data['Capacity'] ?? 25,
                    'Status' => $data['Status'] ?? 'Upcoming',
                    'User_Id' => $data['User_Id'] ?? null,
                    'Orphanage_ID' => $data['Orphanage_ID'] ?? null,
                ];

                $existingEvent = ! empty($data['Event_ID'])
                    ? $records->db()->table('event')->where('Event_ID', (int) $data['Event_ID'])->first()
                    : null;

                if ($existingEvent) {
                    $eventId = (int) $existingEvent->Event_ID;
                    unset($payload['Start_At'], $payload['End_At']);
                    $records->db()->table('event')->where('Event_ID', $eventId)->update($payload);
                    $assignDateSource = $existingEvent->Start_At ?? null;
                } else {
                    $eventId = (int) $records->db()->table('event')->insertGetId($payload, 'Event_ID');
                    $assignDateSource = $data['Start_At'] ?? null;
                }

                if (! empty($data['Staff_Id']) || ! empty($data['Staff_Name'])) {
                    $staffId = ! empty($data['Staff_Id']) && $records->db()->table('staff')->where('Staff_Id', $data['Staff_Id'])->exists()
                        ? (int) $data['Staff_Id']
                        : $records->findOrCreateStaff($data['Staff_Name'] ?? 'Nurse Mary Jenkins');
                    $dutyId = $records->findOrCreateDuty(mb_substr('Event Lead: '.$payload['Title'], 0, 100));
                    $assignDate = ! empty($assignDateSource) ? date('Y-m-d', strtotime($assignDateSource)) : now()->toDateString();
                    $records->assignDuty($staffId, $dutyId, $assignDate);
                }

                $volunteerId = null;
                if (! empty($data['Volunteer_Id']) && $records->db()->table('volunteer')->where('Volunteer_Id', $data['Volunteer_Id'])->exists()) {
                    $volunteerId = (int) $data['Volunteer_Id'];
                } elseif (! empty($data['Volunteer_Name'])) {
                    $volunteerId = $records->findOrCreateVolunteer($data['Volunteer_Name']);
                }

                if ($volunteerId) {
                    $exists = $records->db()->table('event_registration')
                        ->where('Event_Id', $eventId)
                        ->where('Volunteer_Id', $volunteerId)
                        ->exists();
                    if (! $exists) {
                        $records->db()->table('event_registration')->insert([
                            'Event_Id' => $eventId,
                            'Volunteer_Id' => $volunteerId,
                            'Registered_At' => now()->toDateTimeString(),
                            'Status' => 'Registered',
                        ]);
                    }
                }

                $row = $records->db()->table('event')->where('Event_ID', $eventId)->first();
                $records->snapshot();

                return response()->json(['record' => $row]);
            });
        } catch (\Throwable $e) {
            $payload = [
                'Title' => mb_substr(trim($data['Title']), 0, 120),
                'Description' => $data['Description'] ?? null,
                'Event_Type' => $data['Event_Type'] ?? 'Community Care',
                'Location' => $data['Location'] ?? 'HopeHaven Main Campus',
                'Start_At' => ! empty($data['Start_At']) ? date('Y-m-d H:i:s', strtotime($data['Start_At'])) : now()->addDays(7)->toDateTimeString(),
                'End_At' => ! empty($data['End_At']) ? date('Y-m-d H:i:s', strtotime($data['End_At'])) : null,
                'Capacity' => (int) ($data['Capacity'] ?? 25),
                'Status' => $data['Status'] ?? 'Upcoming',
                'User_Id' => isset($data['User_Id']) ? (int) $data['User_Id'] : null,
                'Orphanage_ID' => isset($data['Orphanage_ID']) ? (int) $data['Orphanage_ID'] : null,
            ];
            $defaults = StaffVolunteerRecords::defaultSnapshot();
            if (! empty($data['Event_ID'])) {
                $existingBackup = collect(LocalBackupStore::read(StaffVolunteerRecords::BACKUP_KEY, $defaults)['event'] ?? [])
                    ->first(fn ($item) => (int) ($item['Event_ID'] ?? 0) === (int) $data['Event_ID']);
                if ($existingBackup) {
                    unset($payload['Start_At'], $payload['End_At']);
                }
            }
            $row = LocalBackupStore::upsert(
                StaffVolunteerRecords::BACKUP_KEY,
                'event',
                'Event_ID',
                $payload,
                isset($data['Event_ID']) ? (int) $data['Event_ID'] : null,
                $defaults
            );

            if (! empty($data['Volunteer_Id'])) {
                LocalBackupStore::upsert(
                    StaffVolunteerRecords::BACKUP_KEY,
                    'event-registration',
                    null,
                    [
                        'Event_Id' => (int) $row['Event_ID'],
                        'Volunteer_Id' => (int) $data['Volunteer_Id'],
                        'Registered_At' => now()->toDateTimeString(),
                        'Status' => 'Registered',
                    ],
                    null,
                    $defaults
                );
            }

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    public function save(Request $request, string $resource, StaffVolunteerRecords $records)
    {
        [$table, $key] = $records->definition($resource);
        $data = $request->validate($records->rules($resource));
        $homeId = $data['Orphanage_Id'] ?? $data['Orphanage_ID'] ?? null;
        if ($homeId !== null) {
            app(OrphanageDirectory::class)->resolveIdOrName($homeId);
        }
        $id = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;

        try {
            $row = $records->db()->transaction(function () use ($records, $table, $key, $data, $id) {
                $conn = $records->db();
                if ($key && $id) {
                    abort_unless($conn->table($table)->where($key, $id)->exists(), 404);
                    $conn->table($table)->where($key, $id)->update($data);
                } elseif ($key) {
                    $id = $conn->table($table)->insertGetId($data, $key);
                } elseif ($table === 'duty_assignment') {
                    $records->assignDuty((int) $data['Staff_Id'], (int) $data['Duty_Id'], $data['Assignment_date'] ?? null);

                    return $data;
                } elseif ($table === 'event_registration') {
                    $exists = $conn->table('event_registration')
                        ->where('Event_Id', $data['Event_Id'])
                        ->where('Volunteer_Id', $data['Volunteer_Id'])
                        ->exists();
                    if ($exists) {
                        $conn->table('event_registration')
                            ->where('Event_Id', $data['Event_Id'])
                            ->where('Volunteer_Id', $data['Volunteer_Id'])
                            ->update(['Status' => $data['Status'] ?? 'Registered']);
                    } else {
                        $conn->table('event_registration')->insert([
                            'Event_Id' => $data['Event_Id'],
                            'Volunteer_Id' => $data['Volunteer_Id'],
                            'Registered_At' => $data['Registered_At'] ?? now()->toDateTimeString(),
                            'Status' => $data['Status'] ?? 'Registered',
                        ]);
                    }

                    return $data;
                }

                $row = $conn->table($table)->where($key, $id)->first();
                $records->snapshot();

                return $row;
            });

            return response()->json(['record' => $row]);
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }

            if (! $key) {
                throw $e;
            }

            $defaults = StaffVolunteerRecords::defaultSnapshot();
            $row = LocalBackupStore::upsert(
                StaffVolunteerRecords::BACKUP_KEY,
                $resource,
                $key,
                $data,
                $id ? (int) $id : null,
                $defaults
            );

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    public function update(Request $request, string $resource, int $id, StaffVolunteerRecords $records)
    {
        if ($resource === 'staff') {
            $data = $request->validate([
                'Name' => 'required|string|max:100',
                'Position' => 'nullable|string|max:50',
                'Contact_Number' => 'nullable|string|max:20',
                'Orphanage_Id' => 'nullable|integer',
                'User_Id' => 'nullable|integer',
            ]);

            try {
                $updated = $records->updateStaff($id, $data);
                $row = $records->db()->table('staff')->where('Staff_Id', $id)->first();
                $records->snapshot();

                return response()->json([
                    'ok' => $updated || $row !== null,
                    'record' => $row,
                    'message' => 'Staff updated.',
                ]);
            } catch (\Throwable $e) {
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    throw $e;
                }

                $defaults = StaffVolunteerRecords::defaultSnapshot();
                $row = LocalBackupStore::upsert(
                    StaffVolunteerRecords::BACKUP_KEY,
                    'staff',
                    'Staff_Id',
                    $data,
                    $id,
                    $defaults
                );

                return response()->json([
                    'ok' => true,
                    'record' => $row,
                    'backup_failover' => true,
                    'message' => 'Staff updated.',
                ]);
            }
        }

        if ($resource === 'volunteer') {
            $data = $request->validate([
                'Name' => 'required|string|max:100',
                'Contact_Number' => 'nullable|string|max:20',
                'Email' => 'nullable|email|max:100',
            ]);

            try {
                $updated = $records->updateVolunteer($id, $data);
                $row = $records->db()->table('volunteer')->where('Volunteer_Id', $id)->first();
                $records->snapshot();

                return response()->json([
                    'ok' => $updated || $row !== null,
                    'record' => $row,
                    'message' => 'Volunteer updated.',
                ]);
            } catch (\Throwable $e) {
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    throw $e;
                }

                $defaults = StaffVolunteerRecords::defaultSnapshot();
                $row = LocalBackupStore::upsert(
                    StaffVolunteerRecords::BACKUP_KEY,
                    'volunteer',
                    'Volunteer_Id',
                    $data,
                    $id,
                    $defaults
                );

                return response()->json([
                    'ok' => true,
                    'record' => $row,
                    'backup_failover' => true,
                    'message' => 'Volunteer updated.',
                ]);
            }
        }

        abort(404);
    }

    public function destroy(Request $request, string $resource, StaffVolunteerRecords $records, ?int $id = null)
    {
        if ($id !== null && ! $request->has('record_id')) {
            $request->merge(['record_id' => $id]);
        }

        [$table, $key] = $records->definition($resource);
        $deleteRelated = $request->boolean('delete_related', false);

        if ($key) {
            $recordId = (int) $request->validate(['record_id' => 'required|integer|min:1'])['record_id'];

            try {
                $deleted = $records->db()->transaction(function () use ($records, $table, $key, $recordId, $deleteRelated) {
                    $conn = $records->db();

                    if ($deleteRelated && $table === 'staff') {
                        $conn->table('duty_assignment')->where('Staff_Id', $recordId)->delete();
                        $conn->table('staff_qualification')->where('Staff_Id', $recordId)->delete();
                        $conn->table('training_record')->where('Staff_Id', $recordId)->delete();
                    } elseif ($deleteRelated && $table === 'volunteer') {
                        $conn->table('event_registration')->where('Volunteer_Id', $recordId)->delete();
                        $conn->table('volunteer_attendance')->where('Volunteer_Id', $recordId)->delete();
                        $conn->table('training_record')->where('Volunteer_Id', $recordId)->delete();
                    }

                    return $conn->table($table)->where($key, $recordId)->delete() > 0;
                });

                abort_unless($deleted, 404);
                $records->snapshot();

                return response()->json([
                    'deleted' => true,
                    'resource' => $resource,
                    'record_id' => $recordId,
                ]);
            } catch (\Throwable $e) {
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    throw $e;
                }

                $defaults = StaffVolunteerRecords::defaultSnapshot();
                $snapshot = LocalBackupStore::read(StaffVolunteerRecords::BACKUP_KEY, $defaults);
                $rows = $snapshot[$resource] ?? [];
                $remaining = array_values(array_filter(
                    $rows,
                    fn ($item) => (int) (is_array($item) ? ($item[$key] ?? 0) : ($item->{$key} ?? 0)) !== $recordId
                ));

                abort_unless(count($remaining) < count($rows), 404);

                $snapshot[$resource] = $remaining;
                if ($deleteRelated && $table === 'staff') {
                    $snapshot['duty-assignment'] = array_values(array_filter(
                        $snapshot['duty-assignment'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Staff_Id'] ?? 0) : ($item->Staff_Id ?? 0)) !== $recordId
                    ));
                    $snapshot['staff-qualification'] = array_values(array_filter(
                        $snapshot['staff-qualification'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Staff_Id'] ?? 0) : ($item->Staff_Id ?? 0)) !== $recordId
                    ));
                    $snapshot['training-record'] = array_values(array_filter(
                        $snapshot['training-record'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Staff_Id'] ?? 0) : ($item->Staff_Id ?? 0)) !== $recordId
                    ));
                } elseif ($deleteRelated && $table === 'volunteer') {
                    $snapshot['event-registration'] = array_values(array_filter(
                        $snapshot['event-registration'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Volunteer_Id'] ?? 0) : ($item->Volunteer_Id ?? 0)) !== $recordId
                    ));
                    $snapshot['volunteer-attendance'] = array_values(array_filter(
                        $snapshot['volunteer-attendance'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Volunteer_Id'] ?? 0) : ($item->Volunteer_Id ?? 0)) !== $recordId
                    ));
                    $snapshot['training-record'] = array_values(array_filter(
                        $snapshot['training-record'] ?? [],
                        fn ($item) => (int) (is_array($item) ? ($item['Volunteer_Id'] ?? 0) : ($item->Volunteer_Id ?? 0)) !== $recordId
                    ));
                }

                LocalBackupStore::write(StaffVolunteerRecords::BACKUP_KEY, $snapshot);

                return response()->json([
                    'deleted' => true,
                    'resource' => $resource,
                    'record_id' => $recordId,
                    'backup_failover' => true,
                ]);
            }
        }

        if ($table === 'duty_assignment') {
            $data = $request->validate([
                'Staff_Id' => 'required|integer|min:1',
                'Duty_Id' => 'required|integer|min:1',
            ]);
            $deleted = $records->db()->table('duty_assignment')
                ->where('Staff_Id', (int) $data['Staff_Id'])
                ->where('Duty_Id', (int) $data['Duty_Id'])
                ->delete() > 0;
        } elseif ($table === 'event_registration') {
            $data = $request->validate([
                'Event_Id' => 'required|integer|min:1',
                'Volunteer_Id' => 'required|integer|min:1',
            ]);
            $deleted = $records->db()->table('event_registration')
                ->where('Event_Id', (int) $data['Event_Id'])
                ->where('Volunteer_Id', (int) $data['Volunteer_Id'])
                ->delete() > 0;
        } else {
            abort(400, 'Unsupported delete target.');
        }

        abort_unless($deleted, 404);
        $records->snapshot();

        return response()->json(['deleted' => true, 'resource' => $resource]);
    }
}