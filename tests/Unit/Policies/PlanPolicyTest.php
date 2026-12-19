<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Plan;
use App\Models\User;
use App\Policies\PlanPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PlanPolicy の単体テスト。
 * 管理者（ステータス有効）のみ操作可能であることを検証する。
 * （削除可否の業務ルール・409判定は DestroyAction 側で検証する）
 */
class PlanPolicyTest extends TestCase
{
    use RefreshDatabase;

    private PlanPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        // テスト対象のポリシーを初期化
        $this->policy = new PlanPolicy;
    }

    // 管理者が一覧閲覧を許可される
    public function test_管理者が一覧閲覧を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $this->assertTrue($this->policy->viewAny($admin));
    }

    // 管理者が詳細閲覧を許可される
    public function test_管理者が詳細閲覧を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertTrue($this->policy->view($admin, $plan));
    }

    // 管理者が作成を許可される
    public function test_管理者が作成を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        $this->assertTrue($this->policy->create($admin));
    }

    // 管理者が更新を許可される
    public function test_管理者が更新を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertTrue($this->policy->update($admin, $plan));
    }

    // 管理者が公開を許可される
    public function test_管理者が公開を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertTrue($this->policy->publish($admin, $plan));
    }

    // 管理者がアーカイブを許可される
    public function test_管理者がアーカイブを許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Published,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertTrue($this->policy->archive($admin, $plan));
    }

    // 管理者がアーカイブ解除を許可される
    public function test_管理者がアーカイブ解除を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Archived,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertTrue($this->policy->unarchive($admin, $plan));
    }

    // 管理者が削除認可を通過する（状態・紐づき問わず認可レイヤでは許可）
    public function test_管理者が削除を許可される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        foreach ([PlanStatus::Draft, PlanStatus::Published, PlanStatus::Archived] as $status) {
            $plan = Plan::factory()->create([
                'status' => $status,
                'created_by_user_id' => $admin->id,
                'updated_by_user_id' => $admin->id,
            ]);

            $this->assertTrue($this->policy->delete($admin, $plan));
        }
    }

    // 管理者のステータスが有効でない場合に全操作を拒否される
    public function test_管理者のステータスが有効でない場合に全操作を拒否される(): void
    {
        $creator = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Withdrawn,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        $this->assertFalse($this->policy->viewAny($inactiveAdmin));
        $this->assertFalse($this->policy->view($inactiveAdmin, $plan));
        $this->assertFalse($this->policy->create($inactiveAdmin));
        $this->assertFalse($this->policy->update($inactiveAdmin, $plan));
        $this->assertFalse($this->policy->publish($inactiveAdmin, $plan));
        $this->assertFalse($this->policy->archive($inactiveAdmin, $plan));
        $this->assertFalse($this->policy->unarchive($inactiveAdmin, $plan));
        $this->assertFalse($this->policy->delete($inactiveAdmin, $plan));
    }

    // 受講生が全操作を拒否される
    public function test_受講生が全操作を拒否される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertFalse($this->policy->viewAny($student));
        $this->assertFalse($this->policy->view($student, $plan));
        $this->assertFalse($this->policy->create($student));
        $this->assertFalse($this->policy->update($student, $plan));
        $this->assertFalse($this->policy->publish($student, $plan));
        $this->assertFalse($this->policy->archive($student, $plan));
        $this->assertFalse($this->policy->unarchive($student, $plan));
        $this->assertFalse($this->policy->delete($student, $plan));
    }

    // コーチが全操作を拒否される
    public function test_コーチが全操作を拒否される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertFalse($this->policy->viewAny($coach));
        $this->assertFalse($this->policy->view($coach, $plan));
        $this->assertFalse($this->policy->create($coach));
        $this->assertFalse($this->policy->update($coach, $plan));
        $this->assertFalse($this->policy->publish($coach, $plan));
        $this->assertFalse($this->policy->archive($coach, $plan));
        $this->assertFalse($this->policy->unarchive($coach, $plan));
        $this->assertFalse($this->policy->delete($coach, $plan));
    }

    // ステータスが有効でないユーザーが全操作を拒否される
    public function test_ステータスが有効でないユーザーが全操作を拒否される(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $nonActiveUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertFalse($this->policy->viewAny($nonActiveUser));
        $this->assertFalse($this->policy->view($nonActiveUser, $plan));
        $this->assertFalse($this->policy->create($nonActiveUser));
        $this->assertFalse($this->policy->update($nonActiveUser, $plan));
        $this->assertFalse($this->policy->publish($nonActiveUser, $plan));
        $this->assertFalse($this->policy->archive($nonActiveUser, $plan));
        $this->assertFalse($this->policy->unarchive($nonActiveUser, $plan));
        $this->assertFalse($this->policy->delete($nonActiveUser, $plan));
    }
}
