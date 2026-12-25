<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知一覧の表示用データを準備する Action。
 *
 * ログインユーザー宛の通知を新着順（20件/ページ）で取得し、タブ絞り込みと未読件数を返す。
 *
 * @param  array{
 *     tab?: string|null,
 *     page?: int|null,
 * }  $filters
 *
 * @return array{
 *     notifications: LengthAwarePaginator<int, DatabaseNotification>,
 *     tab: string,
 *     unreadCount: int,
 * }
 */
final class IndexAction
{
    private const PER_PAGE = 20;

    /**
     * @param  array{
     *     tab?: string|null,
     *     page?: int|null,
     * }  $filters
     *
     * @return array<string, mixed>
     */
    public function __invoke(User $user, array $filters = []): array
    {
        // 不正値や未指定は既定値（all）へフォールバックする
        $tab = ($filters['tab'] ?? 'all') === 'unread' ? 'unread' : 'all';

        // 自分宛の通知をベースに、必要に応じて未読のみへ絞り込む
        $query = $user->notifications();

        if ($tab === 'unread') {
            $query->whereNull('read_at');
        }

        // 新着順で20件ページネーションし、クエリ文字列（tab 等）を維持する
        $notifications = $query
            ->latest('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // ヘッダ表示用の未読件数を取得する
        $unreadCount = $user->unreadNotifications()->count();

        return [
            'notifications' => $notifications,
            'tab' => $tab,
            'unreadCount' => $unreadCount,
        ];
    }
}
