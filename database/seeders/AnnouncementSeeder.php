<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 管理者お知らせ（Announcement）および紐づく通知（notifications）の開発用シーダー。
 *
 * 依存順序: UserSeeder → CertificationSeeder → EnrollmentSeeder → 本 Seeder。
 */
final class AnnouncementSeeder extends Seeder
{
    private const NOTIFICATION_TYPE = 'admin_announcement';

    private const NOTIFICATION_CLASS = 'App\\Notifications\\AdminAnnouncementNotification';

    public function run(): void
    {
        if (! Schema::hasTable('announcements') || ! Schema::hasTable('notifications')) {
            $this->command?->warn('AnnouncementSeeder: announcements または notifications テーブルが見つかりません。');

            return;
        }

        $admin = User::query()->where('role', UserRole::Admin->value)->orderBy('created_at')->first();
        if ($admin === null) {
            $this->command?->warn('AnnouncementSeeder: 管理者ユーザーが見つかりません。先に UserSeeder を実行してください。');

            return;
        }

        $activeStudents = $this->resolveActiveStudents();
        if ($activeStudents->isEmpty()) {
            $this->command?->warn('AnnouncementSeeder: 対象となる受講生が見つかりません。先に UserSeeder を実行してください。');

            return;
        }

        $certification = Certification::query()->orderBy('created_at')->first();
        $targetStudent = $activeStudents->firstWhere('email', 'student@certify-lms.test')
            ?? $activeStudents->first();

        $baseTime = now()->subDays(3);

        $this->seedAnnouncementWithNotifications(
            admin: $admin,
            recipients: $activeStudents,
            title: '【運営】年末年始のサポート体制とメンテナンスのお知らせ',
            body: "いつも Certify LMS をご利用ありがとうございます。\n年末年始期間中は一部サポート対応にお時間をいただく場合があります。",
            targetType: AnnouncementTargetType::AllStudents,
            targetCertificationId: null,
            targetUserId: null,
            dispatchedAt: $baseTime->copy(),
        );

        if ($certification !== null) {
            $certRecipients = $this->resolveCertificationStudents($certification->id, $activeStudents);

            $this->seedAnnouncementWithNotifications(
                admin: $admin,
                recipients: $certRecipients,
                title: sprintf('【%s】教材アップデートのお知らせ', $certification->name),
                body: sprintf(
                    "%s の学習教材に補足資料を追加しました。\nマイページまたは通知詳細から内容をご確認ください。",
                    $certification->name,
                ),
                targetType: AnnouncementTargetType::Certification,
                targetCertificationId: $certification->id,
                targetUserId: null,
                dispatchedAt: $baseTime->copy()->addDay(),
            );
        }

        if ($targetStudent !== null) {
            $this->seedAnnouncementWithNotifications(
                admin: $admin,
                recipients: collect([$targetStudent]),
                title: '【個別連絡】学習進捗に関するご案内',
                body: "直近の学習状況を確認いたしました。\n面談予約や質問掲示板もあわせてご活用ください。",
                targetType: AnnouncementTargetType::User,
                targetCertificationId: null,
                targetUserId: $targetStudent->id,
                dispatchedAt: $baseTime->copy()->addDays(2),
            );
        }
    }

    /**
     * @param Collection<int, User> $recipients
     */
    private function seedAnnouncementWithNotifications(
        User $admin,
        Collection $recipients,
        string $title,
        string $body,
        AnnouncementTargetType $targetType,
        ?string $targetCertificationId,
        ?string $targetUserId,
        Carbon $dispatchedAt,
    ): void {
        $announcement = Announcement::query()->create([
            'title' => $title,
            'body' => $body,
            'target_type' => $targetType->value,
            'target_certification_id' => $targetCertificationId,
            'target_user_id' => $targetUserId,
            'dispatched_count' => $recipients->count(),
            'dispatched_at' => $dispatchedAt,
            'created_by' => $admin->id,
            'created_at' => $dispatchedAt,
            'updated_at' => $dispatchedAt,
        ]);

        if ($recipients->isEmpty()) {
            return;
        }

        $rows = [];

        foreach ($recipients as $recipient) {
            $rows[] = [
                'id' => Str::uuid()->toString(),
                'type' => self::NOTIFICATION_CLASS,
                'notifiable_type' => User::class,
                'notifiable_id' => $recipient->id,
                'data' => json_encode([
                    'notification_type' => self::NOTIFICATION_TYPE,
                    'title' => $title,
                    'message' => Str::limit(str_replace(["\r\n", "\r", "\n"], ' ', $body), 120),
                    'body' => $body,
                    'announcement_id' => $announcement->id,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'read_at' => null,
                'created_at' => $dispatchedAt,
                'updated_at' => $dispatchedAt,
            ];
        }

        DB::table('notifications')->insert($rows);
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveActiveStudents(): Collection
    {
        $query = User::query()
            ->where('role', UserRole::Student->value)
            ->orderBy('created_at');

        if (Schema::hasColumn('users', 'status')) {
            $query->whereNotIn('status', ['withdrawn', 'invited']);
        }

        return $query->get();
    }

    /**
     * @param Collection<int, User> $activeStudents
     *
     * @return Collection<int, User>
     */
    private function resolveCertificationStudents(string $certificationId, Collection $activeStudents): Collection
    {
        if (! Schema::hasTable('enrollments')) {
            return $activeStudents;
        }

        $query = DB::table('enrollments')
            ->where('certification_id', $certificationId);

        if (Schema::hasColumn('enrollments', 'status')) {
            $query->whereNotIn('status', ['withdrawn', 'canceled', 'cancelled']);
        }

        $userIds = $query->pluck('user_id')->unique()->values();
        if ($userIds->isEmpty()) {
            return $activeStudents;
        }

        $matched = $activeStudents->whereIn('id', $userIds)->values();

        return $matched->isNotEmpty() ? $matched : $activeStudents;
    }
}
