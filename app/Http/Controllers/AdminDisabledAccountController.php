<?php

namespace App\Http\Controllers;

use App\Models\SchoolYearSetting;
use App\Models\OfficialStudentRecord;
use App\Models\User;
use App\Models\YearLevelAppeal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminDisabledAccountController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $baseQuery = User::query()
            ->where('role', 'voter')
            ->where('is_disabled', true);

        $accounts = (clone $baseQuery)
            ->with([
                'department:id,name',
                'course:id,name',
                'yearLevel:id,name',
                'yearLevelAppeals' => function ($query) {
                    $query->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [YearLevelAppeal::STATUS_PENDING])->latest('id');
                },
            ])
            ->withExists([
                'yearLevelAppeals as has_pending_appeal' => function ($query) {
                    $query->where('status', YearLevelAppeal::STATUS_PENDING);
                },
            ])
            ->orderByDesc('has_pending_appeal')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (User $user) => $this->formatDisabledAccount($user));

        return Inertia::render('DisabledAccounts', [
            'accounts' => $accounts,
            'counts' => [
                'disabled' => (clone $baseQuery)->count(),
                'appeals' => (clone $baseQuery)
                    ->whereHas('yearLevelAppeals', function ($query) {
                        $query->where('status', YearLevelAppeal::STATUS_PENDING);
                    })
                    ->count(),
            ],
        ]);
    }

    public function show(Request $request, User $user): Response|RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        if ($user->role !== 'voter' || ! $user->isDisabled()) {
            return redirect()
                ->route('disabled-accounts')
                ->with('error', 'That account is not currently disabled.');
        }

        $user->loadMissing([
            'department:id,name',
            'course:id,name,duration_years',
            'yearLevel:id,name',
        ]);

        $appeal = $user->currentYearLevelAppeal();
        $appeal?->loadMissing('processor:id,name');

        return Inertia::render('DisabledAccountProcess', [
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'voter_id_number' => $user->voter_id_number,
                'student_id_number' => $user->student_id_number,
                'department' => $user->department?->name,
                'course' => $user->course?->name,
                'year_level' => $user->yearLevel?->name,
                'remaining_years' => $user->remainingCourseYears(),
                'account_expires_at' => $user->account_expires_at?->format('M d, Y'),
                'profile_photo_url' => $user->profilePhotoUrl(),
                'registration_status' => $user->registration_status,
                'is_verified' => (bool) $user->is_verified,
            ],
            'appeal' => $appeal?->toPayload(),
            'school_year_label' => SchoolYearSetting::current()->label(),
        ]);
    }

    public function process(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        if ($user->role !== 'voter' || ! $user->isDisabled()) {
            return redirect()
                ->route('disabled-accounts')
                ->with('error', 'That account is not currently disabled.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $appeal = $user->yearLevelAppeals()
            ->where('status', YearLevelAppeal::STATUS_PENDING)
            ->latest('id')
            ->first();

        if ($validated['action'] === 'reject') {
            if (! $appeal) {
                return back()->with('error', 'This voter has not submitted an appeal to reject.');
            }

            $appeal->update([
                'status' => YearLevelAppeal::STATUS_REJECTED,
                'admin_notes' => $validated['admin_notes'] ?? null,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            return redirect()
                ->route('disabled-accounts')
                ->with('success', 'Appeal rejected. The account stays disabled.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $user, $validated) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $locked->isDisabled()) return;

            $record = OfficialStudentRecord::findByStudentId($locked->student_id_number ?? '');
            if (! $record || $record->removed_at || ! $locked->is_verified || $locked->isGraduated()
                || $locked->isExpired() || $locked->account_expires_at?->isPast() || $locked->isIdenticalNameFlagged()
                || $locked->fraud_review_flagged || $locked->registration_status !== User::STATUS_DISABLED) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'action' => 'This account has another eligibility restriction or no active official record. Review it before restoring access.',
                ]);
            }

            $locked->yearLevelAppeals()->where('status', YearLevelAppeal::STATUS_PENDING)->update([
                'status' => YearLevelAppeal::STATUS_APPROVED,
                'admin_notes' => $validated['admin_notes'] ?? null,
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);
            $locked->forceFill([
                'is_disabled' => false,
                'registration_status' => User::STATUS_ACTIVE,
                'year_level_update_override' => false,
            ])->save();
        });

        return redirect()
            ->route('disabled-accounts')
            ->with('success', 'Account restored. Year level is managed through Official Student Records.');
    }

    private function formatDisabledAccount(User $user): array
    {
        $appeal = $user->yearLevelAppeals->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'voter_id_number' => $user->voter_id_number,
            'department' => $user->department?->name,
            'course' => $user->course?->name,
            'year_level' => $user->yearLevel?->name,
            'has_appeal' => $appeal !== null,
            'has_pending_appeal' => $appeal?->status === YearLevelAppeal::STATUS_PENDING,
            'appeal_status' => $appeal?->status,
            'appeal_submitted_at' => $appeal?->created_at?->format('M d, Y g:i A'),
        ];
    }
}
