<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Policies\NotificationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * NotificationPolicy の判定を検証する Unit テスト。
 * 受講生・コーチの本人宛通知のみ閲覧・既読化が許可され、他人宛や管理者が拒否されることを検証する。
 */
class NotificationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講生が通知一覧表示と全件既読化を許可される(): void
    {
        // Arrange
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // ポリシーを生成して一覧表示・全件既読化の可否を判定
        $policy = new NotificationPolicy;
        $canViewAny = $policy->viewAny($student);
        $canMarkAllAsRead = $policy->markAllAsRead($student);

        // Assert
        // 許可されることを検証
        $this->assertTrue($canViewAny);
        $this->assertTrue($canMarkAllAsRead);
    }

    public function test_コーチが通知一覧表示と全件既読化を許可される(): void
    {
        // Arrange
        // コーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // ポリシーを生成して一覧表示・全件既読化の可否を判定
        $policy = new NotificationPolicy;
        $canViewAny = $policy->viewAny($coach);
        $canMarkAllAsRead = $policy->markAllAsRead($coach);

        // Assert
        // 許可されることを検証
        $this->assertTrue($canViewAny);
        $this->assertTrue($canMarkAllAsRead);
    }

    public function test_卒業済み受講生でも自身の通知の閲覧と既読化が許可される(): void
    {
        // Arrange
        // 卒業済み受講生ユーザーを作成
        $graduatedStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
        ]);
        // 卒業済み受講生宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $graduatedStudent->getMorphClass(),
            'notifiable_id' => $graduatedStudent->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して閲覧・既読化の可否を判定
        $policy = new NotificationPolicy;
        $canView = $policy->view($graduatedStudent, $notification);
        $canMarkAsRead = $policy->markAsRead($graduatedStudent, $notification);

        // Assert
        // 許可されることを検証
        $this->assertTrue($canView);
        $this->assertTrue($canMarkAsRead);
    }

    public function test_本人が自分宛の通知の閲覧を許可される(): void
    {
        // Arrange
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 本人宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $student->getMorphClass(),
            'notifiable_id' => $student->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して閲覧可否を判定
        $policy = new NotificationPolicy;
        $canView = $policy->view($student, $notification);

        // Assert
        // 閲覧が可能であることを検証
        $this->assertTrue($canView);
    }

    public function test_本人が自分宛の通知の既読化を許可される(): void
    {
        // Arrange
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 本人宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $student->getMorphClass(),
            'notifiable_id' => $student->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して既読化可否を判定
        $policy = new NotificationPolicy;
        $canMarkAsRead = $policy->markAsRead($student, $notification);

        // Assert
        // 既読化が可能であることを検証
        $this->assertTrue($canMarkAsRead);
    }

    public function test_他人が他人宛の通知の閲覧を拒否される(): void
    {
        // Arrange
        // 通知所有者の受講生ユーザーを作成
        $owner = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 別の受講生ユーザーを作成
        $other = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 所有者宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $owner->getMorphClass(),
            'notifiable_id' => $owner->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して閲覧可否を判定
        $policy = new NotificationPolicy;
        $canView = $policy->view($other, $notification);

        // Assert
        // 閲覧が不可能であることを検証
        $this->assertFalse($canView);
    }

    public function test_他人が他人宛の通知の既読化を拒否される(): void
    {
        // Arrange
        // 通知所有者のコーチユーザーを作成
        $owner = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // 別のコーチユーザーを作成
        $other = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // 所有者宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $owner->getMorphClass(),
            'notifiable_id' => $owner->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して既読化可否を判定
        $policy = new NotificationPolicy;
        $canMarkAsRead = $policy->markAsRead($other, $notification);

        // Assert
        // 既読化が不可能であることを検証
        $this->assertFalse($canMarkAsRead);
    }

    public function test_管理者は通知一覧と全件既読化を拒否される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        // Act
        // ポリシーを生成して一覧表示・全件既読化の可否を判定
        $policy = new NotificationPolicy;
        $canViewAny = $policy->viewAny($admin);
        $canMarkAllAsRead = $policy->markAllAsRead($admin);

        // Assert
        // 拒否されることを検証
        $this->assertFalse($canViewAny);
        $this->assertFalse($canMarkAllAsRead);
    }

    public function test_管理者は通知の閲覧と既読化を拒否される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 受講生宛の通知レコードを作成
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $student->getMorphClass(),
            'notifiable_id' => $student->getKey(),
            'data' => json_encode([
                'title' => 'テスト通知',
                'message' => 'テストメッセージ',
                'notification_type' => 'chat_message_received',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
        ]);

        // Act
        // ポリシーを生成して閲覧・既読化の可否を判定
        $policy = new NotificationPolicy;
        $canView = $policy->view($admin, $notification);
        $canMarkAsRead = $policy->markAsRead($admin, $notification);

        // Assert
        // 拒否されることを検証
        $this->assertFalse($canView);
        $this->assertFalse($canMarkAsRead);
    }
}
