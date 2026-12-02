<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Http\Requests\QaThread\IndexRequest;
use App\Models\QaReply;
use App\Models\QaThread;
use App\UseCases\QaReply\AdminDestroyReplyAction;
use App\UseCases\QaThread\AdminDestroyThreadAction;
use App\UseCases\QaThread\AdminIndexAction;
use App\UseCases\QaThread\AdminShowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 管理者用質問スレッド・回答の Controller。
 * 受講生・コーチ閲覧不可。管理者のみアクセス可。
 */
class QaThreadAdminController extends Controller
{
    // 質問スレッド 一覧（管理者）
    public function index(IndexRequest $request, AdminIndexAction $action): View
    {
        $filters = $request->validated();
        $result = $action($request->user(), $filters);

        return view('admin.qa-thread.index', [
            'threads' => $result['threads'],
            'certifications' => $result['certifications'],
            'filters' => $filters,
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    // 質問スレッド 詳細（管理者）
    public function show(QaThread $thread, AdminShowAction $action): View
    {
        $result = $action($thread);

        return view('admin.qa-thread.show', [
            'thread' => $result['thread'],
        ]);
    }

    // 質問スレッド 削除（管理者）
    public function destroy(QaThread $thread, AdminDestroyThreadAction $action): RedirectResponse
    {
        $action($thread);

        return redirect()
            ->route('admin.qa-board.index')
            ->with('success', '質問を削除しました。');
    }

    // 回答 削除（管理者）
    public function destroyReply(QaReply $reply, AdminDestroyReplyAction $action): RedirectResponse
    {
        $action($reply);

        return redirect()
            ->back()
            ->with('success', '回答を削除しました。');
    }
}
