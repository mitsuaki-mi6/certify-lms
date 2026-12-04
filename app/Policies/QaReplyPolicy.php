<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板（一般画面：受講中ユーザー）の回答認可ルール。
 * 受講中の受講生は公開済み資格スレッドへの回答投稿・自身の回答更新/削除可 / 受講中かつ担当資格のコーチは公開済み資格スレッドへの回答投稿・自身の回答更新/削除可 / 管理者は別ルート・Action側で制御。
 */
class QaReplyPolicy
{
    // 回答一覧表示
    public function viewAny(User $user): bool
    {
        if ($user->status !== UserStatus::InProgress) {
            return false;
        }

        return in_array($user->role, [UserRole::Coach, UserRole::Student], true);
    }

    // 回答詳細表示
    public function view(User $user, QaReply $qaReply): bool
    {
        if ($user->status !== UserStatus::InProgress) {
            return false;
        }

        $thread = $qaReply->qaThread;
        $certification = $thread?->certification;
        if ($thread === null || $certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($user->role) {
            UserRole::Coach => in_array($certification->id, $user->coachingCertificationIds(), true),
            UserRole::Student => true,
            default => false,
        };
    }

    // 回答投稿（PG02）
    public function create(User $user, ?QaThread $qaThread = null): bool
    {
        if ($user->status !== UserStatus::InProgress || $qaThread === null) {
            return false;
        }

        $certification = $qaThread->certification;
        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($user->role) {
            UserRole::Coach => in_array($certification->id, $user->coachingCertificationIds(), true),
            UserRole::Student => true,
            default => false,
        };
    }

    // 回答更新（PG05・回答投稿者本人のみ）
    public function update(User $user, QaReply $qaReply): bool
    {
        if ($user->status !== UserStatus::InProgress || $qaReply->user_id !== $user->id) {
            return false;
        }

        $thread = $qaReply->qaThread;
        $certification = $thread?->certification;
        if ($thread === null || $certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($user->role) {
            UserRole::Coach => in_array($certification->id, $user->coachingCertificationIds(), true),
            UserRole::Student => true,
            default => false,
        };
    }

    // 回答削除（PG02・回答投稿者本人のみ）
    public function delete(User $user, QaReply $qaReply): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->status !== UserStatus::InProgress || $qaReply->user_id !== $user->id) {
            return false;
        }

        $thread = $qaReply->qaThread;
        $certification = $thread?->certification;
        if ($thread === null || $certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($user->role) {
            UserRole::Coach => in_array($certification->id, $user->coachingCertificationIds(), true),
            UserRole::Student => true,
            default => false,
        };
    }
}
