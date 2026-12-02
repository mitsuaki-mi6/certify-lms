<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\QaReply\StoreRequest;
use App\Http\Requests\QaReply\UpdateRequest;
use App\Models\QaReply;
use App\Models\QaThread;
use App\UseCases\QaReply\DestroyAction;
use App\UseCases\QaReply\StoreAction;
use App\UseCases\QaReply\UpdateAction;
use Illuminate\Http\RedirectResponse;

/**
 * 質問回答の Controller。
 * 受講生・コーチ閲覧可。管理者はアクセス不可。
 */
class QaReplyController extends Controller
{
    // 回答 作成（DB保存）
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $thread = QaThread::query()->find($validated['qa_thread_id'] ?? null);

        $this->authorize('create', [QaReply::class, $thread]);

        $action($request->user(), $validated);

        return redirect()->back()->with('success', '回答を投稿しました。');
    }

    // 回答 更新（DB保存）
    public function update(UpdateRequest $request, QaReply $reply, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $reply);

        $validated = $request->validated();
        $action($reply, $validated);

        return redirect()->back()->with('success', '回答を更新しました。');
    }

    // 回答 削除（DB削除）
    public function destroy(QaReply $reply, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $reply);
        $action($reply);

        return redirect()->back()->with('success', '回答を削除しました。');
    }
}
