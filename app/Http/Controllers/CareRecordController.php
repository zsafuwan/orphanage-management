<?php

namespace App\Http\Controllers;

use App\Services\CareRecords;
use App\Services\ChildPhotos;
use App\Services\OrphanageDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CareRecordController extends Controller
{
    public function snapshot(CareRecords $records)
    {
        return response()->json($records->snapshot())->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, string $resource, CareRecords $records)
    {
        abort_if($resource === 'orphanage', 403);

        [$table, $key] = $records->definition($resource);
        $data = $request->validate($records->rules($resource));
        $id = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;
        if ($resource === 'child') {
            app(OrphanageDirectory::class)->resolveIdOrName($data['Orphanage_Id']);
        }
        $extra = $resource === 'medical'
            ? $request->validate([
                'Next_Clinic_Date' => 'nullable|date_format:Y-m-d',
                'Clinic_Doctor' => 'nullable|string|max:150',
                'Care_Notes' => 'nullable|string',
            ])
            : [];

        $row = DB::transaction(function () use ($table, $key, $data, $id, $resource, $extra) {
            if ($key && $id) {
                abort_unless(DB::table($table)->where($key, $id)->exists(), 404);
                DB::table($table)->where($key, $id)->update($data);
            } elseif ($key) {
                $id = DB::table($table)->insertGetId($data, $key);
            } else {
                DB::table($table)->upsert([$data], ['Education_Id', 'Subject_Id'], ['Subject_Score', 'Subject_Grade']);

                return $data;
            }

            if ($resource === 'medical' && ! empty($data['Child_Id'])) {
                $childId = (int) $data['Child_Id'];
                if (! empty($extra['Next_Clinic_Date'])) {
                    DB::table('Health_Appointment')->insert([
                        'Child_Id' => $childId,
                        'Appointment_Date' => $extra['Next_Clinic_Date'],
                        'Appointment_Purpose' => trim((string) ($extra['Clinic_Doctor'] ?? '')) ?: ('Clinic Review: '.$data['Medical_Diagnosis']),
                    ]);
                }
                if (! empty($extra['Care_Notes'])) {
                    DB::table('Welfare_FollowUp')->insert([
                        'Child_Id' => $childId,
                        'Followup_Date' => $data['Medical_Record_Date'] ?? now()->toDateString(),
                        'Followup_Remarks' => trim((string) $extra['Care_Notes']),
                    ]);
                }
            }

            return DB::table($table)->where($key, $id)->first();
        });

        return response()->json(['record' => $row]);
    }

    public function paper(Request $request, CareRecords $records)
    {
        $data = $request->validate([
            'Child_Id' => $records->rules('education')['Child_Id'],
            'Academic_Year' => 'required|string|max:9',
            'Child_Attendance' => 'nullable|integer|between:0,366',
            'School_Name' => 'nullable|string|max:150',
            'Exam_Name' => 'nullable|string|max:150',
            'Exam_Date' => 'nullable|date_format:Y-m-d',
            'Remarks' => 'nullable|string',
            'subjects' => 'required|array|min:1',
            'subjects.*.name' => 'required|string|max:100|distinct',
            'subjects.*.score' => 'required|numeric|between:0,100',
            'subjects.*.grade' => 'nullable|string|max:5',
        ]);
        DB::transaction(function () use ($data) {
            $education = DB::table('Education_Record')->insertGetId([
                'Child_Id' => $data['Child_Id'], 'Academic_Year' => $data['Academic_Year'],
                'Child_Result' => round(collect($data['subjects'])->avg('score'), 2),
                'Child_Attendance' => $data['Child_Attendance'] ?? null,
            ], 'Education_Id');
            foreach ($data['subjects'] as $subject) {
                $id = DB::table('Subject')->where('Subject_Name', $subject['name'])->value('Subject_Id');
                $id ??= DB::table('Subject')->insertGetId(['Subject_Name' => $subject['name']], 'Subject_Id');
                DB::table('Subject_Result')->insert(['Education_Id' => $education, 'Subject_Id' => $id, 'Subject_Score' => $subject['score'], 'Subject_Grade' => $subject['grade'] ?? null]);
            }

            $metaParts = [];
            if (! empty($data['School_Name'])) {
                $metaParts[] = 'School: '.trim($data['School_Name']);
            }
            if (! empty($data['Exam_Name'])) {
                $metaParts[] = 'Exam: '.trim($data['Exam_Name']);
            }
            if (! empty($data['Exam_Date'])) {
                $metaParts[] = 'ExamDate: '.trim($data['Exam_Date']);
            }
            if (! empty($data['Remarks'])) {
                $metaParts[] = 'Remarks: '.trim($data['Remarks']);
            }
            if (! empty($metaParts)) {
                DB::table('Welfare_FollowUp')->insert([
                    'Child_Id' => $data['Child_Id'],
                    'Followup_Date' => $data['Exam_Date'] ?? now()->toDateString(),
                    'Followup_Remarks' => '[ACADEMIC #'.$education.'] '.implode(' | ', $metaParts),
                ]);
            }
        });

        return response()->json(['saved' => true]);
    }

    public function intake(Request $request, CareRecords $records, ChildPhotos $photos)
    {
        $childRules = $records->rules('child');
        $childRules['Orphanage_Id'] = ['required', 'string', 'max:150'];
        $data = $request->validate([
            ...$childRules,
            'Medical_Diagnosis' => 'nullable|string',
            'Known_Allergies' => 'nullable|string',
            'Intake_Notes' => 'nullable|string',
            'photo' => ChildPhotos::RULES,
        ]);
        unset($data['photo']);
        $path = $request->hasFile('photo') ? $photos->store($request->file('photo')) : null;
        try {
            $id = DB::transaction(function () use ($data, $path) {
                $rawOrphanage = trim((string) $data['Orphanage_Id']);
                $orphanage = app(OrphanageDirectory::class)->resolveIdOrName($rawOrphanage);
                $data['Orphanage_Id'] = (int) $orphanage['Orphanage_Id'];

                $diagnosis = trim((string) ($data['Medical_Diagnosis'] ?? ''));
                $allergies = trim((string) ($data['Known_Allergies'] ?? ''));
                $notes = trim((string) ($data['Intake_Notes'] ?? ''));
                unset($data['Medical_Diagnosis'], $data['Known_Allergies'], $data['Intake_Notes']);
                $data['Child_Photo_Path'] = $path;
                $id = DB::table('Child')->insertGetId($data, 'Child_Id');
                if ($diagnosis !== '' || $allergies !== '') {
                    DB::table('Medical_Record')->insert([
                        'Child_Id' => $id,
                        'Medical_Diagnosis' => $diagnosis !== '' ? $diagnosis : 'Healthy',
                        'Medical_Treatment' => $allergies !== '' ? ('Allergies: '.$allergies) : null,
                        'Medical_Record_Date' => now()->toDateString(),
                    ]);
                }
                if ($notes !== '') {
                    DB::table('Welfare_FollowUp')->insert([
                        'Child_Id' => $id,
                        'Followup_Date' => now()->toDateString(),
                        'Followup_Remarks' => $notes,
                    ]);
                }

                return $id;
            });
        } catch (Throwable $error) {
            $photos->discard($path);
            throw $error;
        }

        if ($path) {
            $photos->syncToDatabase((int) $id, $path);
        }

        return response()->json(['record' => DB::table('Child')->where('Child_Id', $id)->first()]);
    }

    public function photo(string $child, ChildPhotos $photos)
    {
        $row = DB::table('Child')->where('Child_Id', $child)->first();
        abort_unless($row && $row->Child_Photo_Path && preg_match('~^child-photos/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$~', $row->Child_Photo_Path), 404);

        if (Storage::disk('local')->exists($row->Child_Photo_Path)) {
            return Storage::disk('local')->response($row->Child_Photo_Path, null, [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $remote = $photos->fetchFromDatabase((int) $child, (string) $row->Child_Photo_Path);
        abort_unless($remote !== null, 404);

        return response($remote['bytes'], 200, [
            'Content-Type' => $remote['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updatePhoto(Request $request, string $child, ChildPhotos $photos)
    {
        $request->validate(['photo' => ['required', ...ChildPhotos::RULES]]);
        abort_unless(DB::table('Child')->where('Child_Id', $child)->exists(), 404);
        $path = $photos->store($request->file('photo'));
        try {
            $old = DB::transaction(function () use ($child, $path) {
                $row = DB::table('Child')->where('Child_Id', $child)->lockForUpdate()->first();
                abort_unless($row, 404);
                DB::table('Child')->where('Child_Id', $child)->update(['Child_Photo_Path' => $path]);

                return $row->Child_Photo_Path;
            });
        } catch (Throwable $error) {
            $photos->discard($path);
            throw $error;
        }
        $photos->syncToDatabase((int) $child, $path);
        $photos->discard($old);

        return response()->json(['saved' => true]);
    }

    public function deleteChild(string $child, ChildPhotos $photos)
    {
        $childId = (int) $child;
        $oldPhoto = DB::transaction(function () use ($childId) {
            $row = DB::table('Child')->where('Child_Id', $childId)->lockForUpdate()->first();
            abort_unless($row, 404);

            $educationIds = DB::table('Education_Record')
                ->where('Child_Id', $childId)
                ->pluck('Education_Id')
                ->all();

            if (! empty($educationIds)) {
                DB::table('Subject_Result')->whereIn('Education_Id', $educationIds)->delete();
            }

            DB::table('Education_Record')->where('Child_Id', $childId)->delete();
            DB::table('Medical_Record')->where('Child_Id', $childId)->delete();
            DB::table('Health_Appointment')->where('Child_Id', $childId)->delete();
            DB::table('Welfare_FollowUp')->where('Child_Id', $childId)->delete();
            DB::table('Child')->where('Child_Id', $childId)->delete();

            return $row->Child_Photo_Path;
        });

        $photos->deleteFromDatabase($childId);
        $photos->discard($oldPhoto);

        return response()->json(['deleted' => true, 'Child_Id' => $childId]);
    }
}
