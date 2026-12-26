<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;

/**
 * 通知の全件既読化を行う Action。
 *
 * ログインユーザー本人の未読通知（read_at IS NULL）のみをすべて既読化し、更新件数を返す。
 *
 * @return array{
 *     updatedCount: int,
 * }
 */
final class MarkAllAsReadAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(User $user): array
    {
        // ログインユーザー本人の未読通知のみを対象に既読日時を一括更新する
        $updatedCount = $user->unreadNotifications()
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return [
            'updatedCount' => $updatedCount,
        ];
    }
}
