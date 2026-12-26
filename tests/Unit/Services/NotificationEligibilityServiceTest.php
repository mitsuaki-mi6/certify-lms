<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\NotificationEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * NotificationEligibilityService の判定を検証する Unit テスト。
 * 受講中（in_progress）の受講生・コーチのみが配信対象となり、管理者・非受講中ユーザーが除外されることを検証する。
 */
class NotificationEligibilityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講中の受講生が配信対象と判定される(): void
    {
        // Arrange
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($student);

        // Assert
        // 配信対象と判定されることを検証
        $this->assertTrue($result);
    }

    public function test_担当コーチが配信対象と判定される(): void
    {
        // Arrange
        // 受講中（有効）ステータスのコーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($coach);

        // Assert
        // 配信対象と判定されることを検証
        $this->assertTrue($result);
    }

    public function test_退会済みのユーザーが配信対象外と判定される(): void
    {
        // Arrange
        // 退会済みステータスの受講生ユーザーを作成
        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($withdrawnUser);

        // Assert
        // 配信対象外と判定されることを検証
        $this->assertFalse($result);
    }

    public function test_修了済みのユーザーが配信対象外と判定される(): void
    {
        // Arrange
        // 卒業（修了）済みステータスの受講生ユーザーを作成
        $graduatedUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($graduatedUser);

        // Assert
        // 配信対象外と判定されることを検証
        $this->assertFalse($result);
    }

    public function test_招待中のユーザーが配信対象外と判定される(): void
    {
        // Arrange
        // 招待中ステータスの受講生ユーザーを作成
        $invitedUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Invited,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($invitedUser);

        // Assert
        // 配信対象外と判定されることを検証
        $this->assertFalse($result);
    }

    public function test_管理者adminが配信対象外と判定される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // サービスの判定メソッドを実行
        $service = new NotificationEligibilityService;
        $result = $service->canNotify($admin);

        // Assert
        // 配信対象外と判定されることを検証
        $this->assertFalse($result);
    }

    public function test_複数ユーザーから配信対象者のみが抽出される(): void
    {
        // Arrange
        // 適格者（受講生・コーチ）と除外対象（退会済み・管理者）を作成
        $eligibleStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $eligibleCoach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $withdrawnStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $recipients = [
            $eligibleStudent,
            $eligibleCoach,
            $withdrawnStudent,
            $admin,
        ];

        // Act
        // 適格者一覧を抽出
        $service = new NotificationEligibilityService;
        $eligible = $service->filterEligible($recipients);

        // Assert
        // 適格な受講生・コーチのみが抽出されることを検証
        $this->assertCount(2, $eligible);
        $this->assertSame(
            [$eligibleStudent->getKey(), $eligibleCoach->getKey()],
            array_map(static fn (User $user): string => (string) $user->getKey(), $eligible)
        );
    }
}
