<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;
use App\Policies\AnnouncementPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AnnouncementPolicy の判定を検証する Unit テスト。
 * 管理者（admin）のみ一覧閲覧・詳細閲覧・作成が許可され、受講生・コーチは拒否されることを検証する。
 */
class AnnouncementPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_管理者が一覧閲覧を許可される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        // Act
        // ポリシーを生成して一覧閲覧可否を判定
        $policy = new AnnouncementPolicy;
        $canViewAny = $policy->viewAny($admin);

        // Assert
        // 一覧閲覧が可能であることを検証
        $this->assertTrue($canViewAny);
    }

    public function test_管理者が詳細閲覧を許可される(): void
    {
        // Arrange
        // 管理者ユーザーとお知らせインスタンスを用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = new Announcement;

        // Act
        // ポリシーを生成して詳細閲覧可否を判定
        $policy = new AnnouncementPolicy;
        $canView = $policy->view($admin, $announcement);

        // Assert
        // 詳細閲覧が可能であることを検証
        $this->assertTrue($canView);
    }

    public function test_管理者が作成を許可される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        // Act
        // ポリシーを生成して作成可否を判定
        $policy = new AnnouncementPolicy;
        $canCreate = $policy->create($admin);

        // Assert
        // 作成が可能であることを検証
        $this->assertTrue($canCreate);
    }

    public function test_受講生が一覧閲覧_詳細閲覧_作成を拒否される(): void
    {
        // Arrange
        // 受講生ユーザーとお知らせインスタンスを用意
        $student = User::factory()->create([
            'role' => UserRole::Student,
        ]);
        $announcement = new Announcement;

        // Act
        // ポリシーを生成して各操作の可否を判定
        $policy = new AnnouncementPolicy;

        // Assert
        // すべての操作が拒否されることを検証
        $this->assertFalse($policy->viewAny($student));
        $this->assertFalse($policy->view($student, $announcement));
        $this->assertFalse($policy->create($student));
    }

    public function test_コーチが一覧閲覧_詳細閲覧_作成を拒否される(): void
    {
        // Arrange
        // コーチユーザーとお知らせインスタンスを用意
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
        ]);
        $announcement = new Announcement;

        // Act
        // ポリシーを生成して各操作の可否を判定
        $policy = new AnnouncementPolicy;

        // Assert
        // すべての操作が拒否されることを検証
        $this->assertFalse($policy->viewAny($coach));
        $this->assertFalse($policy->view($coach, $announcement));
        $this->assertFalse($policy->create($coach));
    }
}
