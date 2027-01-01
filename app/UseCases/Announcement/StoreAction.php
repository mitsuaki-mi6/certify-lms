<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 管理者お知らせの配信実行処理を行う Action。
 *
 * 対象受講生を抽出し、履歴保存とアプリ内通知・メール送信をトランザクション整合で実行する。
 * 対象受講生が 0 件の場合も誤操作の証跡として dispatched_count = 0 で履歴を保存する。
 */
final class StoreAction
{
    /**
     * @param  array{
     *     title: string,
     *     body: string,
     *     target_type: string,
     *     target_certification_id?: ?string,
     *     target_user_id?: ?string,
     * }  $attributes
     */
    public function __invoke(User $admin, array $attributes): Announcement
    {
        $targetType = AnnouncementTargetType::from($attributes['target_type']);
        $targetCertificationId = $attributes['target_certification_id'] ?? null;
        $targetUserId = $attributes['target_user_id'] ?? null;

        $recipients = $this->resolveRecipients(
            targetType: $targetType,
            targetCertificationId: $targetCertificationId,
            targetUserId: $targetUserId,
        );

        return DB::transaction(function () use ($admin, $attributes, $targetType, $targetCertificationId, $targetUserId, $recipients): Announcement {
            $now = now();

            // お知らせ配信履歴を保存する（0件の場合も証跡として残す）
            $announcement = Announcement::query()->create([
                'title' => $attributes['title'],
                'body' => $attributes['body'],
                'target_type' => $targetType->value,
                'target_certification_id' => $targetType === AnnouncementTargetType::Certification ? $targetCertificationId : null,
                'target_user_id' => $targetType === AnnouncementTargetType::User ? $targetUserId : null,
                'dispatched_count' => $recipients->count(),
                'dispatched_at' => $now,
                'created_by' => $admin->id,
            ]);

            if ($recipients->isEmpty()) {
                return $announcement;
            }

            // コミット後に対象受講生へアプリ内通知・メールを配信する
            DB::afterCommit(function () use ($announcement, $recipients): void {
                $notification = new AdminAnnouncementNotification(
                    announcementId: $announcement->id,
                    title: $announcement->title,
                    body: $announcement->body,
                );

                foreach ($recipients as $recipient) {
                    $recipient->notify($notification);
                }
            });

            return $announcement;
        });
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveRecipients(
        AnnouncementTargetType $targetType,
        ?string $targetCertificationId,
        ?string $targetUserId,
    ): Collection {
        return match ($targetType) {
            AnnouncementTargetType::AllStudents => User::query()
                ->where('role', UserRole::Student)
                ->where('status', UserStatus::InProgress)
                ->orderBy('id')
                ->get(),
            AnnouncementTargetType::Certification => User::query()
                ->where('role', UserRole::Student)
                ->where('status', UserStatus::InProgress)
                ->whereHas('enrollments', function ($query) use ($targetCertificationId): void {
                    $query->where('certification_id', $targetCertificationId)
                        ->where('status', EnrollmentStatus::Learning);
                })
                ->orderBy('id')
                ->get(),
            AnnouncementTargetType::User => User::query()
                ->where('id', $targetUserId)
                ->where('role', UserRole::Student)
                ->where('status', UserStatus::InProgress)
                ->get(),
        };
    }
}
