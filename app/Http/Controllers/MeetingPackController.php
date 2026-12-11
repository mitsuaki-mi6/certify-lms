<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingPack\IndexRequest;
use App\Http\Requests\MeetingPack\StoreRequest;
use App\Http\Requests\MeetingPack\UpdateRequest;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\ArchiveAction;
use App\UseCases\MeetingPack\DestroyAction;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\PublishAction;
use App\UseCases\MeetingPack\ShowAction;
use App\UseCases\MeetingPack\StoreAction;
use App\UseCases\MeetingPack\UnarchiveAction;
use App\UseCases\MeetingPack\UpdateAction;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 管理者向け面談パックマスタ管理の Controller。
 * 管理者のみアクセス可。受講生・コーチはアクセス不可。
 */
class MeetingPackController extends Controller
{
    // 面談パック 一覧
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $this->authorize('viewAny', MeetingPack::class);

        $filters = $request->validated();
        $result = $action($filters);

        return view('meeting-pack.management.index', [
            'plans' => $result['plans'],
            'keyword' => $result['keyword'],
            'status' => $result['status'],
        ]);
    }

    // 面談パック 新規作成画面
    public function create(): View
    {
        $this->authorize('create', MeetingPack::class);

        return view('meeting-pack.management.create');
    }

    // 面談パック 新規作成（DB保存）
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', MeetingPack::class);

        $action($request->user(), $request->validated());

        return redirect()
            ->route('admin.meeting-packs.index')
            ->with('success', '面談パックを下書きとして作成しました。');
    }

    // 面談パック 詳細
    public function show(MeetingPack $plan, ShowAction $action): View
    {
        $this->authorize('view', $plan);

        $result = $action($plan);

        return view('meeting-pack.management.show', [
            'plan' => $result['plan'],
        ]);
    }

    // 面談パック 編集画面
    public function edit(MeetingPack $plan): View
    {
        $this->authorize('update', $plan);

        return view('meeting-pack.management.edit', [
            'plan' => $plan,
        ]);
    }

    // 面談パック 更新
    public function update(UpdateRequest $request, MeetingPack $plan, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $plan);

        $action($request->user(), $plan, $request->validated());

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを更新しました。');
    }

    // 面談パック 削除
    public function destroy(MeetingPack $plan, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $plan);

        try {
            $action($plan);
        } catch (DomainException) {
            abort(409, '公開中の面談パックは削除できません。先に下書きに戻すか、アーカイブしてください。');
        }

        return redirect()
            ->route('admin.meeting-packs.index')
            ->with('success', '面談パックを削除しました。');
    }

    // 面談パック 公開
    public function publish(Request $request, MeetingPack $plan, PublishAction $action): RedirectResponse
    {
        $this->authorize('publish', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを公開しました。');
    }

    // 面談パック アーカイブ
    public function archive(Request $request, MeetingPack $plan, ArchiveAction $action): RedirectResponse
    {
        $this->authorize('archive', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックをアーカイブしました。');
    }

    // 面談パック 下書きへ戻す
    public function unarchive(Request $request, MeetingPack $plan, UnarchiveAction $action): RedirectResponse
    {
        $this->authorize('unarchive', $plan);

        try {
            $action($request->user(), $plan);
        } catch (DomainException) {
            abort(409);
        }

        return redirect()
            ->route('admin.meeting-packs.show', $plan)
            ->with('success', '面談パックを下書きに戻しました。');
    }
}
