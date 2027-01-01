<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Announcement\StoreRequest;
use App\Models\Announcement;
use App\UseCases\Announcement\CreateAction;
use App\UseCases\Announcement\IndexAction;
use App\UseCases\Announcement\ShowAction;
use App\UseCases\Announcement\StoreAction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * 管理者お知らせ配信の Controller。
 * 管理者（admin）のみアクセス可。編集・削除・再配信は行わない。
 */
class AnnouncementController extends Controller
{
    // 配信履歴一覧表示
    public function index(IndexAction $action): View
    {
        $this->authorize('viewAny', Announcement::class);

        $announcements = $action();

        return view('announcement.management.index', [
            'announcements' => $announcements,
        ]);
    }

    // 新規配信フォーム表示
    public function create(CreateAction $action): View
    {
        $this->authorize('create', Announcement::class);

        $data = $action();

        return view('announcement.management.create', $data);
    }

    // お知らせ配信実行（DB保存・通知送信）
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $this->authorize('create', Announcement::class);

        $validated = $request->validated();
        $announcement = $action($request->user(), $validated);

        return redirect()
            ->route('admin.announcements.show', $announcement)
            ->with('success', "お知らせを配信しました ({$announcement->dispatched_count} 件)。");
    }

    // 配信履歴詳細表示
    public function show(Announcement $announcement, ShowAction $action): View
    {
        $this->authorize('view', $announcement);

        $announcement = $action($announcement);

        return view('announcement.management.show', [
            'announcement' => $announcement,
        ]);
    }
}
