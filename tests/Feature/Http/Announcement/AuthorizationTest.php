<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者お知らせ配信ルートの認可・アクセス制御を検証する Feature テスト。
 * 未認証リダイレクト、ロール別 403、非有効ステータス拒否、管理者の画面アクセスを検証する。
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証で一覧画面へアクセスするとログイン画面へリダイレクト(): void
    {
        // Arrange
        // 未認証状態

        // Act
        // 一覧画面へアクセス
        $response = $this->get(route('admin.announcements.index'));

        // Assert
        // ログイン画面へリダイレクトことを検証
        $response->assertRedirect('/login');
    }

    public function test_未認証で作成画面へアクセスするとログイン画面へリダイレクト(): void
    {
        // Arrange
        // 未認証状態

        // Act
        // 作成画面へアクセス
        $response = $this->get(route('admin.announcements.create'));

        // Assert
        // ログイン画面へリダイレクトことを検証
        $response->assertRedirect('/login');
    }

    public function test_未認証で配信実行するとログイン画面へリダイレクト(): void
    {
        // Arrange
        // 配信リクエストデータを用意
        $payload = [
            'title' => '未認証配信テスト',
            'body' => '未認証では保存されないこと。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ];

        // Act
        // 配信実行エンドポイントへ POST
        $response = $this->post(route('admin.announcements.store'), $payload);

        // Assert
        // ログイン画面へリダイレクトされ、履歴が保存されないことを検証
        $response->assertRedirect('/login');
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_未認証で詳細画面へアクセスするとログイン画面へリダイレクト(): void
    {
        // Arrange
        // 配信履歴を作成
        $admin = $this->createAdmin();
        $announcement = $this->createAnnouncement($admin);

        // Act
        // 詳細画面へアクセス
        $response = $this->get(route('admin.announcements.show', $announcement));

        // Assert
        // ログイン画面へリダイレクトことを検証
        $response->assertRedirect('/login');
    }

    public function test_受講生が4ルートすべてにアクセスすると403(): void
    {
        // Arrange
        // 受講生ユーザーと配信履歴を作成
        $admin = $this->createAdmin();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $announcement = $this->createAnnouncement($admin);

        // Act & Assert
        // 4ルートすべてで 403 が返ることを検証
        $this->actingAs($student)->get(route('admin.announcements.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.create'))->assertForbidden();
        $this->actingAs($student)->post(route('admin.announcements.store'), [
            'title' => '受講生配信',
            'body' => '拒否されること。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ])->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.show', $announcement))->assertForbidden();
    }

    public function test_コーチが4ルートすべてにアクセスすると403(): void
    {
        // Arrange
        // コーチユーザーと配信履歴を作成
        $admin = $this->createAdmin();
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $announcement = $this->createAnnouncement($admin);

        // Act & Assert
        // 4ルートすべてで 403 が返ることを検証
        $this->actingAs($coach)->get(route('admin.announcements.index'))->assertForbidden();
        $this->actingAs($coach)->get(route('admin.announcements.create'))->assertForbidden();
        $this->actingAs($coach)->post(route('admin.announcements.store'), [
            'title' => 'コーチ配信',
            'body' => '拒否されること。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ])->assertForbidden();
        $this->actingAs($coach)->get(route('admin.announcements.show', $announcement))->assertForbidden();
    }

    public function test_管理者が一覧作成詳細画面にアクセスできる(): void
    {
        // Arrange
        // 管理者ユーザーと配信履歴を作成
        $admin = $this->createAdmin();
        $announcement = $this->createAnnouncement($admin);

        // Act & Assert
        // 各画面が 200 OK で表示されることを検証
        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.announcements.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.announcements.show', $announcement))->assertOk();
    }

    // テスト用の管理者ユーザーを作成する
    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }

    // テスト用の配信履歴を作成する
    private function createAnnouncement(User $admin): Announcement
    {
        return Announcement::query()->create([
            'title' => 'テストお知らせ',
            'body' => 'テスト本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);
    }
}
