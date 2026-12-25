<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知詳細の表示用データを準備する Action。
 *
 * 認可済みの通知レコードをビューへ渡す形式に整形して返す。
 *
 * @return array{
 *     notification: DatabaseNotification,
 * }
 */
final class ShowAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(DatabaseNotification $notification): array
    {
        // Controller / Policy で認可済みの通知をそのまま返却する（追加リレーションは不要）
        return [
            'notification' => $notification,
        ];
    }
}
