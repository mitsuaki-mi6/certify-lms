<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\UseCases\Announcement\StoreAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * StoreAction の配信対象抽出・履歴保存・通知送信を検証する Feature テスト。
 * 全受講生指定 / 資格指定 / ユーザー指定、0件時の証跡保存、不要対象指定の除外、履歴属性と通知内容を検証する。
 */
class StoreActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_全受講生指定で受講中生のみに配信され履歴が保存される(): void
    {
        // Arrange
        // 通知をフェイク化し、管理者・受講中生・非対象ユーザーを作成
        Notification::fake();
        $admin = $this->createAdmin();
        $studentA = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $studentB = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $graduatedStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $action = new StoreAction;

        // Act
        // 全受講生指定でお知らせを配信
        $announcement = $action($admin, [
            'title' => '全体連絡',
            'body' => '受講中の皆様への案内です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ]);

        // Assert
        // 履歴件数と受講中生2名への通知送信を検証
        $this->assertInstanceOf(Announcement::class, $announcement);
        $this->assertSame(2, $announcement->dispatched_count);
        $this->assertDatabaseHas('announcements', [
            'id' => $announcement->id,
            'dispatched_count' => 2,
        ]);
        Notification::assertSentTo($studentA, AdminAnnouncementNotification::class);
        Notification::assertSentTo($studentB, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($graduatedStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($coach, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($admin, AdminAnnouncementNotification::class);
    }

    public function test_資格指定で受講中かつ学習中の受講生のみに配信される(): void
    {
        // Arrange
        // 資格・管理者・受講登録条件違いの受講生を作成
        Notification::fake();
        $certification = Certification::factory()->create();
        $otherCertification = Certification::factory()->create();
        $admin = $this->createAdmin();

        $targetStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        Enrollment::factory()->create([
            'user_id' => $targetStudent->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);

        $passedStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        Enrollment::factory()->create([
            'user_id' => $passedStudent->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Passed,
        ]);

        $otherCertStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        Enrollment::factory()->create([
            'user_id' => $otherCertStudent->id,
            'certification_id' => $otherCertification->id,
            'status' => EnrollmentStatus::Learning,
        ]);

        $action = new StoreAction;

        // Act
        // 資格指定でお知らせを配信
        $announcement = $action($admin, [
            'title' => '資格別連絡',
            'body' => '対象資格を学習中の案内です。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
        ]);

        // Assert
        // 受講中かつ学習中の受講生のみに配信されることを検証
        $this->assertSame(1, $announcement->dispatched_count);
        Notification::assertSentTo($targetStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($passedStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($otherCertStudent, AdminAnnouncementNotification::class);
    }

    public function test_ユーザー指定で対象が受講中生なら配信され非対象なら0件で履歴保存される(): void
    {
        // Arrange
        // 受講中生と卒業生を作成
        Notification::fake();
        $admin = $this->createAdmin();
        $activeStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $graduatedStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
        ]);
        $action = new StoreAction;

        // Act
        // 受講中生を指定して配信し、続けて非対象ユーザーを指定して配信
        $sentAnnouncement = $action($admin, [
            'title' => '個別連絡',
            'body' => '対象者への案内です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $activeStudent->id,
        ]);
        $skippedAnnouncement = $action($admin, [
            'title' => '対象外連絡',
            'body' => '非対象者への案内です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $graduatedStudent->id,
        ]);

        // Assert
        // 受講中生は1件配信、非対象は0件で履歴が残ることを検証
        $this->assertSame(1, $sentAnnouncement->dispatched_count);
        $this->assertSame(0, $skippedAnnouncement->dispatched_count);
        $this->assertDatabaseHas('announcements', ['id' => $sentAnnouncement->id, 'dispatched_count' => 1]);
        $this->assertDatabaseHas('announcements', ['id' => $skippedAnnouncement->id, 'dispatched_count' => 0]);
        Notification::assertSentTo($activeStudent, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($graduatedStudent, AdminAnnouncementNotification::class);
    }

    public function test_対象0件でも履歴が保存されるが通知はされない(): void
    {
        // Arrange
        // 対象受講生が存在しない状態で管理者を作成
        Notification::fake();
        $admin = $this->createAdmin();
        $action = new StoreAction;

        // Act
        // 全受講生指定で配信を実行
        $announcement = $action($admin, [
            'title' => '0件テスト',
            'body' => '対象不在時の証跡確認です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ]);

        // Assert
        // 履歴が0件で保存され、通知が一切送信されないことを検証
        $this->assertSame(0, $announcement->dispatched_count);
        $this->assertDatabaseHas('announcements', [
            'id' => $announcement->id,
            'dispatched_count' => 0,
        ]);
        Notification::assertNothingSent();
    }

    public function test_配信対象種別に応じて不要な対象指定が除外されて保存される(): void
    {
        // Arrange
        // 資格・受講生・管理者を作成
        Notification::fake();
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = $this->createAdmin();
        $action = new StoreAction;

        // Act
        // 全受講生指定なのに資格ID・ユーザーIDを混在させて実行
        $announcement = $action($admin, [
            'title' => '除外確認',
            'body' => '不要な対象指定が除外されるか確認します。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => $certification->id,
            'target_user_id' => $student->id,
        ]);

        // Assert
        // 不要な対象指定が null で保存されていることを検証
        $this->assertNull($announcement->target_certification_id);
        $this->assertNull($announcement->target_user_id);
    }

    public function test_配信履歴の配信日時と作成者および通知内容が正しく設定される(): void
    {
        // Arrange
        // 時刻を固定し、管理者と受講中生を作成
        Notification::fake();
        $fixedNow = Carbon::create(2027, 1, 1, 13, 0, 0);
        Carbon::setTestNow($fixedNow);

        $admin = $this->createAdmin();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $action = new StoreAction;

        try {
            // Act
            // お知らせを配信
            $announcement = $action($admin, [
                'title' => '重要タイトル',
                'body' => '重要本文です。',
                'target_type' => AnnouncementTargetType::User->value,
                'target_user_id' => $student->id,
            ]);

            // Assert
            // 配信日時・作成者・通知ペイロードの内容を検証
            $this->assertTrue($announcement->dispatched_at->equalTo($fixedNow));
            $this->assertSame($admin->id, $announcement->created_by);
            Notification::assertSentTo(
                $student,
                AdminAnnouncementNotification::class,
                function (AdminAnnouncementNotification $notification) use ($announcement, $student): bool {
                    $payload = $notification->toArray($student);

                    return ($payload['announcement_id'] ?? null) === $announcement->id
                        && ($payload['title'] ?? null) === '重要タイトル'
                        && ($payload['body'] ?? null) === '重要本文です。';
                }
            );
        } finally {
            // テスト終了後に固定時刻を解除
            Carbon::setTestNow();
        }
    }

    // テスト用の管理者ユーザーを作成する
    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }
}
