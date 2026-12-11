<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MeetingPackStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\User;

/**
 * 面談パックのマスタ管理の認可ルール。
 * 面談パック管理画面の全操作は管理者のみ。受講生 / コーチはアクセス拒否
 */
class MeetingPackPolicy
{
    private function isActiveAdmin(User $user): bool
    {
        return $user->status === UserStatus::InProgress
            && $user->role === UserRole::Admin;
    }

    // 管理者 面談パック一覧表示
    public function viewAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パック詳細表示
    public function view(User $user, MeetingPack $meetingPack): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パック作成
    public function create(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パック更新
    public function update(User $user, MeetingPack $meetingPack): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パック削除（公開中は削除不可）
    public function delete(User $user, MeetingPack $meetingPack): bool
    {
        if (! $this->isActiveAdmin($user)) {
            return false;
        }

        return $meetingPack->status !== MeetingPackStatus::Published;
    }

    // 管理者 面談パック公開処理
    public function publish(User $user, MeetingPack $meetingPack): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パックアーカイブ処理
    public function archive(User $user, MeetingPack $meetingPack): bool
    {
        return $this->isActiveAdmin($user);
    }

    // 管理者 面談パックアーカイブ解除処理
    public function unarchive(User $user, MeetingPack $meetingPack): bool
    {
        return $this->isActiveAdmin($user);
    }
}
