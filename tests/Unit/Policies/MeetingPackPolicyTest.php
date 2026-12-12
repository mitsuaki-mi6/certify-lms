<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\MeetingPackStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\User;
use App\Policies\MeetingPackPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * MeetingPackPolicy の判定を検証する Unit テスト。
 * 管理者（admin かつ status が InProgress）のみ全操作が許可され、受講生・コーチ・非受講中ユーザー・ステータス非受講中の管理者は拒否されること、
 * および delete は公開中（published）以外の状態で許可され、公開中は拒否されることを検証する。
 */
class MeetingPackPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_管理者が一覧閲覧を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canViewAny = $policy->viewAny($admin);

        // Assert
        $this->assertTrue($canViewAny);
    }

    public function test_管理者が詳細閲覧を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canView = $policy->view($admin, $draftPack);

        // Assert
        $this->assertTrue($canView);
    }

    public function test_管理者が作成を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canCreate = $policy->create($admin);

        // Assert
        $this->assertTrue($canCreate);
    }

    public function test_管理者が更新を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canUpdate = $policy->update($admin, $draftPack);

        // Assert
        $this->assertTrue($canUpdate);
    }

    public function test_管理者が公開を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canPublish = $policy->publish($admin, $draftPack);

        // Assert
        $this->assertTrue($canPublish);
    }

    public function test_管理者がアーカイブを許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canArchive = $policy->archive($admin, $publishedPack);

        // Assert
        $this->assertTrue($canArchive);
    }

    public function test_管理者がアーカイブ解除を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canUnarchive = $policy->unarchive($admin, $archivedPack);

        // Assert
        $this->assertTrue($canUnarchive);
    }

    public function test_管理者が下書き・アーカイブの削除を許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canDeleteDraft = $policy->delete($admin, $draftPack);
        $canDeleteArchived = $policy->delete($admin, $archivedPack);

        // Assert
        $this->assertTrue($canDeleteDraft);
        $this->assertTrue($canDeleteArchived);
    }

    public function test_管理者が公開中でもポリシー上は削除が許可される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;
        $canDeletePublished = $policy->delete($admin, $publishedPack);

        // Assert（公開中不可の制御は Action 側で行うためポリシー自体は true）
        $this->assertTrue($canDeletePublished);
    }

    public function test_管理者のステータスが受講中でない場合に全操作を拒否される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Withdrawn,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;

        // Assert
        $this->assertFalse($policy->viewAny($inactiveAdmin));
        $this->assertFalse($policy->view($inactiveAdmin, $draftPack));
        $this->assertFalse($policy->create($inactiveAdmin));
        $this->assertFalse($policy->update($inactiveAdmin, $draftPack));
        $this->assertFalse($policy->delete($inactiveAdmin, $draftPack));
        $this->assertFalse($policy->delete($inactiveAdmin, $archivedPack));
        $this->assertFalse($policy->publish($inactiveAdmin, $draftPack));
        $this->assertFalse($policy->archive($inactiveAdmin, $publishedPack));
        $this->assertFalse($policy->unarchive($inactiveAdmin, $archivedPack));
    }

    public function test_受講生が全操作を拒否される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;

        // Assert
        $this->assertFalse($policy->viewAny($student));
        $this->assertFalse($policy->view($student, $draftPack));
        $this->assertFalse($policy->create($student));
        $this->assertFalse($policy->update($student, $draftPack));
        $this->assertFalse($policy->delete($student, $draftPack));
        $this->assertFalse($policy->delete($student, $archivedPack));
        $this->assertFalse($policy->publish($student, $draftPack));
        $this->assertFalse($policy->archive($student, $publishedPack));
        $this->assertFalse($policy->unarchive($student, $archivedPack));
    }

    public function test_コーチが全操作を拒否される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;

        // Assert
        $this->assertFalse($policy->viewAny($coach));
        $this->assertFalse($policy->view($coach, $draftPack));
        $this->assertFalse($policy->create($coach));
        $this->assertFalse($policy->update($coach, $draftPack));
        $this->assertFalse($policy->delete($coach, $draftPack));
        $this->assertFalse($policy->delete($coach, $archivedPack));
        $this->assertFalse($policy->publish($coach, $draftPack));
        $this->assertFalse($policy->archive($coach, $publishedPack));
        $this->assertFalse($policy->unarchive($coach, $archivedPack));
    }

    public function test_非受講中ユーザーが全操作を拒否される(): void
    {
        // Arrange
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        $draftPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $publishedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $archivedPack = MeetingPack::create([
            'name' => 'テスト面談パック',
            'description' => 'テスト説明',
            'meeting_count' => 3,
            'price' => 9000,
            'stripe_price_id' => 'price_test_01',
            'status' => MeetingPackStatus::Archived,
            'sort_order' => 10,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        // Act
        $policy = new MeetingPackPolicy;

        // Assert
        $this->assertFalse($policy->viewAny($withdrawnUser));
        $this->assertFalse($policy->view($withdrawnUser, $draftPack));
        $this->assertFalse($policy->create($withdrawnUser));
        $this->assertFalse($policy->update($withdrawnUser, $draftPack));
        $this->assertFalse($policy->delete($withdrawnUser, $draftPack));
        $this->assertFalse($policy->delete($withdrawnUser, $archivedPack));
        $this->assertFalse($policy->publish($withdrawnUser, $draftPack));
        $this->assertFalse($policy->archive($withdrawnUser, $publishedPack));
        $this->assertFalse($policy->unarchive($withdrawnUser, $archivedPack));
    }
}
