<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Http\Requests\QaThread\IndexRequest;
use App\Http\Requests\QaThread\StoreRequest;
use App\Http\Requests\QaThread\UpdateRequest;
use App\Models\Certification;
use App\Models\QaThread;
use App\UseCases\QaThread\DestroyAction;
use App\UseCases\QaThread\IndexAction;
use App\UseCases\QaThread\ResolveAction;
use App\UseCases\QaThread\ShowAction;
use App\UseCases\QaThread\StoreAction;
use App\UseCases\QaThread\UpdateAction;
use App\UseCases\QaThread\UnresolveAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 質問スレッドの Controller。
 * 受講生・コーチ閲覧可。管理者はアクセス不可。
 */
class QaThreadController extends Controller
{
    //  質問スレッド 一覧
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $filters = $request->validated();
        $result = $action($request->user(), $filters);

        return view('qa-thread.index', [
            'threads' => $result['threads'],
            'certifications' => $result['certifications'],
            'filters' => $filters,
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    //  質問スレッド 詳細
    public function show(QaThread $thread, ShowAction $action): View
    {
        $this->authorize('view', $thread);

        $result = $action($thread);

        return view('qa-thread.show', [
            'thread' => $result['thread'],
        ]);
    }

    //  質問スレッド 作成画面
    public function create(): View
    {
        $this->authorize('create', QaThread::class);

        $certifications = Certification::query()
            ->published()
            ->orderBy('id')
            ->get();

        return view('qa-thread.create', [
            'certifications' => $certifications,
        ]);
    }

    // 質問スレッド 作成（DB保存）
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', QaThread::class);

        $thread = $action($request->user(), $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を投稿しました。');
    }

    // 質問スレッド 編集画面
    public function edit(QaThread $thread): View
    {
        $this->authorize('update', $thread);

        $thread->load('certification');

        return view('qa-thread.edit', [
            'thread' => $thread,
        ]);
    }

    // 質問スレッド 更新
    public function update(UpdateRequest $request, QaThread $thread, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $thread);

        $action($thread, $request->validated());

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を更新しました。');
    }

    // 質問スレッド 削除
    public function destroy(QaThread $thread, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $thread);

        try {
            $action($thread);
        } catch (\DomainException $e) {
            return redirect()
                ->route('qa-board.show', $thread)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('qa-board.index')
            ->with('success', '質問を削除しました。');
    }

    // 質問スレッド 解決済みにする
    public function resolve(QaThread $thread, ResolveAction $action): RedirectResponse
    {
        $this->authorize('resolve', $thread);

        $action($thread);

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を解決済みにしました。');
    }

    // 質問スレッド 未解決にする
    public function unresolve(QaThread $thread, UnresolveAction $action): RedirectResponse
    {
        $this->authorize('unresolve', $thread);

        $action($thread);

        return redirect()
            ->route('qa-board.show', $thread)
            ->with('success', '質問を未解決に戻しました。');
    }
}
