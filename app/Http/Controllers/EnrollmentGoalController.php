<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EnrollmentGoal\StoreRequest;
use App\Http\Requests\EnrollmentGoal\UpdateRequest;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\UseCases\EnrollmentGoal\DestroyAction;
use App\UseCases\EnrollmentGoal\MarkAchievedAction;
use App\UseCases\EnrollmentGoal\ShowAction;
use App\UseCases\EnrollmentGoal\StoreAction;
use App\UseCases\EnrollmentGoal\UnmarkAchievedAction;
use App\UseCases\EnrollmentGoal\UpdateAction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * 個人学習目標の Controller。
 * 操作は受講生本人のみ(閲覧・コーチ/管理者の認可は EnrollmentPolicy / EnrollmentGoalPolicy で制御)。
 */
class EnrollmentGoalController extends Controller
{
    // 目標 作成(DB保存)
    public function store(StoreRequest $request, Enrollment $enrollment, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', [EnrollmentGoal::class, $enrollment]);

        $validated = $request->validated();
        $action($enrollment, $validated);

        return redirect()
            ->route('enrollments.show', $enrollment)
            ->with('success', '目標を追加しました。');
    }

    // 目標 編集画面表示
    public function edit(EnrollmentGoal $goal, ShowAction $action): View
    {
        $this->authorize('update', $goal);

        $goal = $action($goal);

        return view('enrollment-goal.edit', [
            'goal' => $goal,
        ]);
    }

    // 目標 更新(DB保存)
    public function update(UpdateRequest $request, EnrollmentGoal $goal, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $goal);

        $validated = $request->validated();
        $goal = $action($goal, $validated);

        return redirect()
            ->route('enrollments.show', $goal->enrollment_id)
            ->with('success', '目標を更新しました。');
    }

    // 目標 削除(DB物理削除)
    public function destroy(EnrollmentGoal $goal, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $goal);

        $enrollmentId = $goal->enrollment_id;
        $action($goal);

        return redirect()
            ->route('enrollments.show', $enrollmentId)
            ->with('success', '目標を削除しました。');
    }

    // 目標 達成マーク
    public function markAchieved(EnrollmentGoal $goal, MarkAchievedAction $action): RedirectResponse
    {
        $this->authorize('markAchieved', $goal);

        $goal = $action($goal);

        return redirect()
            ->route('enrollments.show', $goal->enrollment_id)
            ->with('success', '目標を達成済にしました。');
    }

    // 目標 達成解除
    public function unmarkAchieved(EnrollmentGoal $goal, UnmarkAchievedAction $action): RedirectResponse
    {
        $this->authorize('unmarkAchieved', $goal);

        $goal = $action($goal);

        return redirect()
            ->route('enrollments.show', $goal->enrollment_id)
            ->with('success', '目標を未達成に戻しました。');
    }
}
