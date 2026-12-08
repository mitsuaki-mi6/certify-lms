<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板（一般画面：受講中ユーザー）の質問スレッド認可ルール。
 * 受講中の受講生は公開済み資格スレッドの閲覧・作成・自身のスレッド更新/削除/解決状態切替可 / 受講中かつ担当資格のコーチは公開済み資格スレッドの閲覧可 / 管理者は別ルート・Action側で制御。
 */
class QaThreadPolicy
{
    // 一覧表示（PG01）
    public function viewAny(User $auth): bool
    {
        if ($auth->status !== UserStatus::InProgress) {
            return false;
        }

        return in_array($auth->role, [UserRole::Coach, UserRole::Student], true);
    }

    // スレッド詳細表示（PG02）
    public function view(User $auth, QaThread $qaThread): bool
    {
        if ($auth->status !== UserStatus::InProgress) {
            return false;
        }

        $certification = $qaThread->certification;
        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($auth->role) {
            UserRole::Coach => $certification->coaches->contains('id', $auth->id),
            UserRole::Student => true,
            default => false,
        };
    }

    // 新規投稿（PG03）
    public function create(User $auth, ?Certification $certification = null): bool
    {
        if ($auth->role !== UserRole::Student || $auth->status !== UserStatus::InProgress) {
            return false;
        }

        if ($certification !== null) {
            return $certification->status === CertificationStatus::Published;
        }

        return true;
    }

    // 更新（PG02）
    public function update(User $auth, QaThread $qaThread): bool
    {
        $certification = $qaThread->certification;
        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return $auth->role === UserRole::Student
            && $auth->status === UserStatus::InProgress
            && $qaThread->user_id === $auth->id;
    }

    // 削除（PG02）
    public function delete(User $auth, QaThread $qaThread): bool
    {
        if ($auth->role === UserRole::Admin) {
            return true;
        }

        return $auth->role === UserRole::Student
            && $auth->status === UserStatus::InProgress
            && $qaThread->user_id === $auth->id
            && $qaThread->certification?->status === CertificationStatus::Published;
    }

    // 解決済みにする（PG02）
    public function resolve(User $auth, QaThread $qaThread): bool
    {
        return $auth->role === UserRole::Student
            && $auth->status === UserStatus::InProgress
            && $qaThread->user_id === $auth->id
            && $qaThread->certification?->status === CertificationStatus::Published;
    }

    // 解決済みを解除する（PG02）
    public function unresolve(User $auth, QaThread $qaThread): bool
    {
        return $auth->role === UserRole::Student
            && $auth->status === UserStatus::InProgress
            && $qaThread->user_id === $auth->id
            && $qaThread->certification?->status === CertificationStatus::Published;
    }
}
