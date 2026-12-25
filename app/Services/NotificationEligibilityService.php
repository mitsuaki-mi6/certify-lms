<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

/**
 * 通知配信対象（受信者）を判定する Service。
 *
 * 送信者本人・管理者（admin）・受講中（in_progress）以外のユーザーを除外し、
 * チャット・Q&A・面談などの通知呼び出し元から共通で参照する。
 */
final class NotificationEligibilityService
{
    /**
     * 指定ユーザーへ通知を配信してよいか判定する。
     */
    public function canNotify(User $recipient, int|string|null $actorId = null): bool
    {
        if ($actorId !== null && (string) $recipient->getKey() === (string) $actorId) {
            return false;
        }

        if ($recipient->role === UserRole::Admin) {
            return false;
        }

        if ($recipient->status !== UserStatus::InProgress) {
            return false;
        }

        return in_array($recipient->role, [
            UserRole::Student,
            UserRole::Coach,
        ], true);
    }

    /**
     * 受信者一覧から通知対象のみを抽出する。
     *
     * @param iterable<int, User> $recipients
     *
     * @return list<User>
     */
    public function filterEligible(iterable $recipients, int|string|null $actorId = null): array
    {
        $eligible = [];

        foreach ($recipients as $recipient) {
            if ($this->canNotify($recipient, $actorId)) {
                $eligible[] = $recipient;
            }
        }

        return $eligible;
    }
}
