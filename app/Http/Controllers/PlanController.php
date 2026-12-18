<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Plan\IndexRequest;
use App\Http\Requests\Plan\StoreRequest;
use App\Http\Requests\Plan\UpdateRequest;
use App\Models\Plan;
use App\UseCases\Plan\ArchiveAction;
use App\UseCases\Plan\DestroyAction;
use App\UseCases\Plan\IndexAction;
use App\UseCases\Plan\PublishAction;
use App\UseCases\Plan\ShowAction;
use App\UseCases\Plan\StoreAction;
use App\UseCases\Plan\UnarchiveAction;
use App\UseCases\Plan\UpdateAction;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 管理者向けプランマスタ管理の Controller。
 * 管理者のみアクセス可。受講生・コーチはアクセス不可。
 */
final class PlanController extends Controller
{
    // プラン 一覧
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $this->authorize('viewAny', Plan::class);

        $filters = $request->validated();
        $result = $action($filters);

        return view('plan.management.index', [
            'plans' => $result['plans'],
            'keyword' => $result['keyword'],
            'status' => $result['status'],
        ]);
    }

    // プラン 新規作成画面
    public function create(): View
    {
        $this->authorize('create', Plan::class);

        return view('plan.management.create');
    }

    // プラン 新規作成（DB保存）
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', Plan::class);

        $action($request->validated(), $request->user());

        return redirect()
            ->route('admin.plans.index')
            ->with('success', 'プランを下書きとして作成しました。');
    }

    // プラン 詳細
    public function show(Plan $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        $result = $action($plan);

        return view('plan.management.show', [
            'plan' => $result['plan'],
        ]);
    }

    // プラン 編集画面
    public function edit(Plan $plan): View
    {
        $this->authorize('update', $plan);

        return view('plan.management.edit', [
            'plan' => $plan,
        ]);
    }

    // プラン 更新
    public function update(UpdateRequest $request, Plan $plan, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $plan);

        $action($plan, $request->validated(), $request->user());

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを更新しました。');
    }

    // プラン 削除
    public function destroy(Plan $plan, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $plan);

        try {
            $action($plan);
        } catch (DomainException $e) {
            $message = match ($e->getMessage()) {
                'has_users' => 'このプランは受講者が紐づいているため削除できません。',
                default => '下書き状態のプランのみ削除できます。先に下書きに戻すか、アーカイブを利用してください。',
            };

            abort(409, $message);
        }

        return redirect()
            ->route('admin.plans.index')
            ->with('success', 'プランを削除しました。');
    }

    // プラン 公開
    public function publish(Request $request, Plan $plan, PublishAction $action): RedirectResponse
    {
        $this->authorize('publish', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを公開しました。');
    }

    // プラン アーカイブ
    public function archive(Request $request, Plan $plan, ArchiveAction $action): RedirectResponse
    {
        $this->authorize('archive', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランをアーカイブしました。');
    }

    // プラン 下書きへ戻す
    public function unarchive(Request $request, Plan $plan, UnarchiveAction $action): RedirectResponse
    {
        $this->authorize('unarchive', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.plans.show', $plan)
            ->with('success', 'プランを下書きに戻しました。');
    }
}
