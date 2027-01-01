<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * 管理者お知らせ配信実行（POST /admin/announcements）の配信対象・通知・バリデーションを検証する Feature テスト。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_全受講生配信で対象受講生のみに通知メールが送られ詳細へ遷移(): void
    {
        // Arrange
        // 通知をフェイク化し、管理者・受講中受講生・退会済み受講生・コーチを作成
        Notification::fake();

        $admin = $this->createAdmin();
        $activeStudentA = $this->createStudent(['status' => UserStatus::InProgress]);
        $activeStudentB = $this->createStudent(['status' => UserStatus::InProgress]);
        $inactiveStudent = $this->createStudent(['status' => UserStatus::Withdrawn]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // 全受講生向けのお知らせ配信を実行
        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '全体連絡テスト',
            'body' => '全受講生へのお知らせ本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ]);

        // Assert
        // 詳細画面へのリダイレクト・フラッシュ・履歴保存・対象外除外・通知内容を確認
        $announcement = Announcement::query()->firstOrFail();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを配信しました (2 件)。');

        $this->assertSame(AnnouncementTargetType::AllStudents->value, $announcement->target_type->value);
        $this->assertSame(2, $announcement->dispatched_count);
        $this->assertNotNull($announcement->dispatched_at);
        $this->assertSame($admin->id, $announcement->created_by);

        Notification::assertSentTo(
            [$activeStudentA, $activeStudentB],
            AdminAnnouncementNotification::class,
            function (AdminAnnouncementNotification $notification, array $channels, User $notifiable) use ($announcement): bool {
                $this->assertContains('database', $channels);
                $this->assertContains('mail', $channels);

                $payload = $notification->toArray($notifiable);
                $this->assertSame('admin_announcement', $payload['notification_type'] ?? null);
                $this->assertSame($announcement->id, $payload['announcement_id'] ?? null);
                $this->assertSame('全体連絡テスト', $payload['title'] ?? null);

                $mailMessage = $notification->toMail($notifiable);
                $this->assertInstanceOf(MailMessage::class, $mailMessage);
                $this->assertSame('Certify LMS 全体連絡テスト', $mailMessage->subject);

                return true;
            }
        );
        Notification::assertNotSentTo($inactiveStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($coach, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($admin, AdminAnnouncementNotification::class);
    }

    public function test_資格指定配信で指定資格の受講中受講生のみに通知メールが送られ詳細へ遷移(): void
    {
        // Arrange
        // 資格2件と、受講中・非受講中（不合格/修了相当）・別資格受講中の受講生を作成
        Notification::fake();

        $admin = $this->createAdmin();
        $targetCert = Certification::factory()->create();
        $otherCert = Certification::factory()->create();

        $learningStudent = $this->createStudent(['status' => UserStatus::InProgress]);
        $nonLearningStudent = $this->createStudent(['status' => UserStatus::InProgress]);
        $otherCertStudent = $this->createStudent(['status' => UserStatus::InProgress]);

        $nonLearningStatus = $this->resolveNonLearningEnrollmentStatus();

        $this->createEnrollment($learningStudent, $targetCert, EnrollmentStatus::Learning);
        $this->createEnrollment($nonLearningStudent, $targetCert, $nonLearningStatus);
        $this->createEnrollment($otherCertStudent, $otherCert, EnrollmentStatus::Learning);

        // Act
        // 資格指定でお知らせ配信を実行
        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '資格別連絡テスト',
            'body' => '対象資格の受講中受講生へのお知らせです。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $targetCert->id,
        ]);

        // Assert
        // 対象資格の受講中受講生のみへ通知され、履歴に資格IDと件数1が保存されることを確認
        $announcement = Announcement::query()->firstOrFail();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを配信しました (1 件)。');

        $this->assertSame(AnnouncementTargetType::Certification->value, $announcement->target_type->value);
        $this->assertSame($targetCert->id, $announcement->target_certification_id);
        $this->assertSame(1, $announcement->dispatched_count);

        Notification::assertSentTo($learningStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($nonLearningStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($otherCertStudent, AdminAnnouncementNotification::class);
    }

    public function test_ユーザー指定配信で指定受講生のみに通知メールが送られ詳細へ遷移(): void
    {
        // Arrange
        // 管理者と配信対象・非対象の受講生を作成
        Notification::fake();

        $admin = $this->createAdmin();
        $targetStudent = $this->createStudent(['status' => UserStatus::InProgress]);
        $otherStudent = $this->createStudent(['status' => UserStatus::InProgress]);

        // Act
        // ユーザー指定でお知らせ配信を実行
        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '個別連絡テスト',
            'body' => '指定受講生へのお知らせです。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $targetStudent->id,
        ]);

        // Assert
        // 指定受講生のみへ通知され、履歴にユーザーIDと件数1が保存されることを確認
        $announcement = Announcement::query()->firstOrFail();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを配信しました (1 件)。');

        $this->assertSame(AnnouncementTargetType::User->value, $announcement->target_type->value);
        $this->assertSame($targetStudent->id, $announcement->target_user_id);
        $this->assertSame(1, $announcement->dispatched_count);

        Notification::assertSentTo($targetStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($otherStudent, AdminAnnouncementNotification::class);
    }

    public function test_対象0件でもdispatched_count_0で保存し通知送信ゼロで遷移(): void
    {
        // Arrange
        // 配信対象となる受講中受講生が存在しない状態を作成
        Notification::fake();

        $admin = $this->createAdmin();
        $this->createStudent(['status' => UserStatus::Withdrawn]);

        // Act
        // 0件状態で配信を実行
        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '0件配信テスト',
            'body' => '対象受講生が0件のケースです。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ]);

        // Assert
        // dispatched_count = 0 で履歴保存され、通知は送信されないことを確認
        $announcement = Announcement::query()->firstOrFail();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを配信しました (0 件)。');

        $this->assertSame(0, $announcement->dispatched_count);
        Notification::assertNothingSent();
    }

    public function test_必須未入力_空白のみ_文字数超過でバリデーションエラーとなり未保存(): void
    {
        // Arrange
        // 必須未入力・空白のみ・文字数超過の入力パターンを用意
        Notification::fake();
        $admin = $this->createAdmin();

        $invalidCases = [
            '必須未入力' => [
                'title' => '',
                'body' => '',
                'target_type' => '',
            ],
            '空白のみ' => [
                'title' => "   \t  ",
                'body' => " \n  ",
                'target_type' => AnnouncementTargetType::AllStudents->value,
            ],
            '文字数超過' => [
                'title' => str_repeat('あ', 201),
                'body' => str_repeat('い', 5001),
                'target_type' => AnnouncementTargetType::AllStudents->value,
            ],
        ];

        foreach ($invalidCases as $payload) {
            // Act
            // 作成画面から不正な入力で送信
            $response = $this->actingAs($admin)
                ->from(route('admin.announcements.create'))
                ->post(route('admin.announcements.store'), $payload);

            // Assert
            // 作成画面へリダイレクトされ、title / body のバリデーションエラーとなることを確認
            $response->assertRedirect(route('admin.announcements.create'));
            $response->assertSessionHasErrors(['title', 'body']);
        }

        $this->assertDatabaseCount('announcements', 0);
        Notification::assertNothingSent();
    }

    public function test_存在しない資格_i_d_ユーザー_i_dでエラーとなり未保存_未送信(): void
    {
        // Arrange
        // 存在しない ID を指定するための準備
        Notification::fake();
        $admin = $this->createAdmin();

        // Act & Assert: 存在しない資格ID
        // exists ルールで弾かれ、履歴保存・通知送信が行われないことを確認
        $certResponse = $this->actingAs($admin)
            ->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), [
                'title' => '不正資格IDテスト',
                'body' => '本文です。',
                'target_type' => AnnouncementTargetType::Certification->value,
                'target_certification_id' => '99999999-9999-9999-9999-999999999999',
            ]);

        $certResponse->assertRedirect(route('admin.announcements.create'));
        $certResponse->assertSessionHasErrors(['target_certification_id']);

        // Act & Assert: 存在しないユーザーID
        // exists ルールで弾かれ、履歴保存・通知送信が行われないことを確認
        $userResponse = $this->actingAs($admin)
            ->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), [
                'title' => '不正ユーザーIDテスト',
                'body' => '本文です。',
                'target_type' => AnnouncementTargetType::User->value,
                'target_user_id' => '99999999-9999-9999-9999-999999999999',
            ]);

        $userResponse->assertRedirect(route('admin.announcements.create'));
        $userResponse->assertSessionHasErrors(['target_user_id']);

        $this->assertDatabaseCount('announcements', 0);
        Notification::assertNothingSent();
    }

    // テスト用の管理者ユーザーを作成する
    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }

    // テスト用の受講生ユーザーを作成する
    private function createStudent(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ], $attributes));
    }

    // テスト用の受講レコードを作成する
    private function createEnrollment(User $student, Certification $certification, EnrollmentStatus $status): Enrollment
    {
        return Enrollment::factory()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => $status->value,
        ]);
    }

    // 受講中以外の EnrollmentStatus ケースを取得する
    private function resolveNonLearningEnrollmentStatus(): EnrollmentStatus
    {
        foreach (EnrollmentStatus::cases() as $case) {
            if ($case !== EnrollmentStatus::Learning) {
                return $case;
            }
        }

        return EnrollmentStatus::Learning;
    }
}
