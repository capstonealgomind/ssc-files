<?php

namespace App\Services;

use App\Models\OfficialStudentRecord as Record;
use App\Models\SchoolYearSetting;
use App\Models\User;
use App\Models\YearLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolYearRollover
{
    public function __construct(private StudentYearSync $studentYears) {}

    public function run(int $start, int $end, ?string $confirmedFingerprint): array
    {
        try {
            return DB::transaction(function () use ($start, $end, $confirmedFingerprint) {
                $year = SchoolYearSetting::query()->lockForUpdate()->findOrFail(SchoolYearSetting::current()->id);
                if ($start < $year->start_year) {
                    throw ValidationException::withMessages(['start_year' => 'Use the current school year or advance to a later year.']);
                }
                if ($start === $year->start_year && $end === $year->end_year) {
                    return ['saved' => true, 'graduated' => 0];
                }

                $graduates = $review = [];
                if ($start > $year->start_year) {
                    $records = Record::all()->groupBy(fn (Record $record) => Record::studentId($record->student_id));
                    $levels = YearLevel::all();
                    $voters = User::where('role', 'voter')->whereNull('graduation')
                        ->with('course')->orderBy('id')->lockForUpdate()->get();
                    $accountCounts = $voters->countBy(fn (User $voter) => Record::studentId($voter->student_id_number ?? ''));

                    foreach ($voters as $voter) {
                        $id = Record::studentId($voter->student_id_number ?? '');
                        $matches = $records->get($id);
                        $record = $accountCounts->get($id) === 1 && $matches?->count() === 1 ? $matches->first() : null;
                        $academics = $this->studentYears->academics($voter, $record, $year, $levels);
                        $row = ['id' => $voter->id, 'name' => $voter->name, 'student_id' => $voter->student_id_number] + $academics;
                        if ($academics['level'] < 1 || $academics['duration'] < $academics['level']) {
                            $review[] = $row + ['reason' => 'Official year level or course duration is missing, ambiguous, or inconsistent.'];
                        } elseif ($academics['level'] === $academics['duration']) {
                            $graduates[] = $row;
                        }
                    }
                }

                $preview = ['from' => $year->label(), 'to' => "$start - $end",
                    'start_year' => $start, 'end_year' => $end, 'graduates' => $graduates, 'review' => $review];
                $fingerprint = hash('sha256', json_encode($preview, JSON_THROW_ON_ERROR));
                if ($confirmedFingerprint === null) {
                    return ['saved' => false, 'preview' => $preview, 'fingerprint' => $fingerprint];
                }
                if (! hash_equals($fingerprint, $confirmedFingerprint)) {
                    throw ValidationException::withMessages(['start_year' => 'School year or student records changed. Review a new preview before confirming.']);
                }

                foreach ($graduates as $graduate) {
                    User::whereKey($graduate['id'])->update(['graduation' => json_encode([
                        'start_year' => $year->start_year, 'end_year' => $year->end_year,
                        'course' => $graduate['course'], 'year_level' => $graduate['year_level'],
                    ], JSON_THROW_ON_ERROR)]);
                }
                $year->update(['start_year' => $start, 'end_year' => $end, 'allow_year_level_edit' => false]);
                SchoolYearSetting::forgetCurrent();
                User::syncExpiriesForCurrentSchoolYear();

                return ['saved' => true, 'graduated' => count($graduates)];
            }, 5);
        } finally {
            SchoolYearSetting::forgetCurrent();
        }
    }
}
