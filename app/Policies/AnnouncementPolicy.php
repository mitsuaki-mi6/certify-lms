<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;

/**
 * 管理者お知らせ配信（S-B-08）の認可ルール。
 * 一覧閲覧・詳細閲覧・配信実行は管理者（admin）のみ許可し、編集・削除・再配信は行わない。
 */
class AnnouncementPolicy
{
    // お知らせ配信履歴一覧表示
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    // お知らせ配信履歴詳細表示
    public function view(User $user, Announcement $announcement): bool
    {
        return $user->role === UserRole::Admin;
    }

    // お知らせ新規配信実行
    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
