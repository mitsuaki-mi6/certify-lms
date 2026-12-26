<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Notification\IndexRequest;
use App\UseCases\Notification\IndexAction;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use App\UseCases\Notification\ShowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * 通知の Controller。
 * 受講生・コーチ利用可。管理者はアクセス不可。
 */
class NotificationController extends Controller
{
    // 通知一覧
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $filters = $request->validated();
        $result = $action($request->user(), $filters);

        return view('notifications.index', [
            'notifications' => $result['notifications'],
            'tab' => $result['tab'],
            'unreadCount' => $result['unreadCount'],
        ]);
    }

    // 通知詳細
    public function show(DatabaseNotification $notification, ShowAction $action): View
    {
        $this->authorize('view', $notification);

        $result = $action($notification);

        return view('notifications.show', [
            'notification' => $result['notification'],
        ]);
    }

    // 通知個別既読化＆遷移（フラッシュメッセージなし）
    public function markAsRead(DatabaseNotification $notification, MarkAsReadAction $action): RedirectResponse
    {
        $this->authorize('markAsRead', $notification);

        $result = $action($notification);

        return redirect()->to($result['redirectUrl']);
    }

    // 通知全件既読化
    public function markAllAsRead(Request $request, MarkAllAsReadAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('notifications.index')
            ->with('success', 'すべての通知を既読にしました。');
    }
}
