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
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * 質問回答の Controller。
 * 受講生・コーチ閲覧可。管理者はアクセス不可。
 */
class QaReplyController extends Controller
{
    // 回答 作成（DB保存）
    public function store(StoreRequest $request, QaThread $thread, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', [QaReply::class, $thread]);

        $validated = $request->validated();

        $action($thread, $request->user(), $validated);

        return redirect()->back()->with('success', '回答を投稿しました。');
    }

    // 回答 編集画面表示
    public function edit(QaThread $thread, QaReply $reply): View
    {
        $this->authorize('update', $reply);

        return view('qa-thread.reply-edit', [
            'thread' => $thread,
            'reply' => $reply,
        ]);
    }

    // 回答 更新（DB保存）
    public function update(UpdateRequest $request, QaThread $thread, QaReply $reply, UpdateAction $action): RedirectResponse
    {
        $this->authorize('update', $reply);

        $validated = $request->validated();
        $action($reply, $validated);

        return redirect()->route('qa-board.show', $thread)->with('success', '回答を更新しました。');
    }

    // 回答 削除（DB削除）
    public function destroy(QaThread $thread, QaReply $reply, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $reply);
        $action($reply);

        return redirect()->back()->with('success', '回答を削除しました。');
    }
}
