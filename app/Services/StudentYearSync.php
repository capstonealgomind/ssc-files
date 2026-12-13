<?php

namespace App\Services;

use App\Models\OfficialStudentRecord as Record;
use App\Models\SchoolYearSetting;
use App\Models\User;
use App\Models\YearLevel;

class StudentYearSync
{
    public function __construct(private OfficialStudentVerification $verification) {}

    public function plan(array $rows, array $rowNumbers): array
    {
        $users = User::where('role', 'voter')->with(['course', 'yearLevel'])->get()
            ->groupBy(fn (User $user) => Record::studentId($user->student_id_number ?? ''));
        $levels = YearLevel::all()->groupBy(fn (YearLevel $level) => $this->verification->yearLevelKey($level->name));
        $updates = $details = $issues = [];
        $unchanged = 0;

        foreach ($rows as $id => $row) {
            $matches = $users->get($id);
            $level = $levels->get($this->verification->yearLevelKey($row['year_level'] ?? ''));
            $user = $matches?->first();
            $target = $level?->first();
            $message = match (true) {
                $matches?->count() > 1 => 'Student ID matches multiple registered accounts.',
                ! $target || $level->count() !== 1 => 'Year level does not match a unique configured year level.',
                $user && ! $user->isGraduated() && ! $this->verification->programNamesMatch($row['course'] ?? null, $user->course?->name) => 'Official course differs from the registered course.',
                $user && ! $user->isGraduated() && (! $user->course || $target->sort_order < 1 || $target->sort_order > $user->course->duration_years) => 'Year level is outside the duration of the registered course.',
                default => null,
            };
            $entry = ['row' => $rowNumbers[$id] ?? null, 'student_id' => (string) $id];
            if ($message) {
                $issues[] = $entry + ['message' => $message];
            }
            if ($user && $matches->count() === 1 && ! $user->isGraduated()) {
                $updates[] = [$user, $message ? null : $target];
            }
            if ($message || ! $user || $user->isGraduated()) {
                continue;
            }
            if ((int) $user->year_level_id === (int) $target->id) {
                $unchanged++;
                continue;
            }
            $details[] = $entry + ['account_id' => $user->id, 'from' => $user->yearLevel?->name, 'to' => $target->name];
        }

        return [['account_updated' => count($details), 'account_unchanged' => $unchanged,
            'account_changes' => $details, 'account_issues' => $issues], $updates];
    }

    public function academics(User $user, ?Record $record, SchoolYearSetting $year, $levels): array
    {
        $snapshot = json_decode($record?->outgoing_academics ?? 'null', true);
        $captured = ($snapshot['start_year'] ?? null) === $year->start_year;
        $outgoingLevel = $captured
            ? ($snapshot['year_level'] ?? null) : $record?->year_level;
        $outgoingCourse = $captured ? ($snapshot['course'] ?? null) : $record?->course;
        $key = $this->verification->yearLevelKey($outgoingLevel ?? '');
        $matches = $levels->filter(fn (YearLevel $level) => $this->verification->yearLevelKey($level->name) === $key);
        $level = $matches->count() === 1 ? $matches->first() : null;

        return [
            'start_year' => $year->start_year, 'end_year' => $year->end_year,
            'course' => $user->course?->name, 'duration' => (int) ($user->course?->duration_years ?? 0),
            'year_level' => $outgoingLevel,
            'level' => $this->verification->programNamesMatch($outgoingCourse, $user->course?->name) ? (int) ($level?->sort_order ?? 0) : 0,
        ];
    }

    public function apply(array $updates, SchoolYearSetting $year): void
    {
        foreach ($updates as [$user, $target]) {
            if ($target) {
                $user->year_level_updated_school_year_start = $year->start_year;
            }
            $changed = $target && (int) $user->year_level_id !== (int) $target->id;
            if ($changed) {
                $user->year_level_id = $target->id;
                $user->setRelation('yearLevel', $target);
                if ($user->is_verified && ! $user->isExpired() && ! $user->isDisabled()) {
                    $user->account_expires_at = $user->calculateAccountExpiresAt(schoolYear: $year);
                }
            }
            if ($user->isDirty()) {
                $user->save();
            }
        }
    }
}
