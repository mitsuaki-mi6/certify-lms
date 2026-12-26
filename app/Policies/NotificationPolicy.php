<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知（DatabaseNotification）の閲覧・既読化認可ルール。
 * 受講生・コーチは自身の通知のみ閲覧・既読化可 / 管理者は不可。
 * 卒業済みユーザーも過去の通知を閲覧できるよう active-learning / InProgress 制限はかけない。
 */
class NotificationPolicy
{
    // 通知一覧表示
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Coach, UserRole::Student], true);
    }

    // 通知詳細表示（本人のみ）
    public function view(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    // 通知既読化（本人のみ）
    public function markAsRead(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    // 全件既読化
    public function markAllAsRead(User $user): bool
    {
        return $this->viewAny($user);
    }

    // 本人宛の通知か判定
    private function isOwner(User $user, DatabaseNotification $notification): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return (string) $notification->notifiable_id === (string) $user->getKey()
            && $notification->notifiable_type === $user->getMorphClass();
    }
}
