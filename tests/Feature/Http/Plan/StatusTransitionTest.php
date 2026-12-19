<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者向けプラン状態遷移（publish / archive / unarchive）の検証。
 * 認証・認可、正常遷移、不正遷移（409）、存在しないID（404）を確認する。
 */
class StatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが状態遷移でログイン画面へリダイレクトされdbが更新されない(): void
    {
        // Arrange: 初期状態のプランを作成
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);

        // Act: 未認証状態で publish / archive / unarchive エンドポイントへ送信
        $publishResponse = $this->post(route('admin.plans.publish', $plan));
        $archiveResponse = $this->post(route('admin.plans.archive', $plan));
        $unarchiveResponse = $this->post(route('admin.plans.unarchive', $plan));

        // Assert: すべてログイン画面へリダイレクトされ、DBが更新されていないこと
        $publishResponse->assertStatus(302);
        $publishResponse->assertRedirect('/login');
        $archiveResponse->assertStatus(302);
        $archiveResponse->assertRedirect('/login');
        $unarchiveResponse->assertStatus(302);
        $unarchiveResponse->assertRedirect('/login');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => PlanStatus::Draft->value,
        ]);
    }

    public function test_受講生・コーチ・無効な管理者が状態遷移で403になりdbが更新されない(): void
    {
        // Arrange: 受講生・コーチ・無効な管理者と初期状態のプランを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $inactiveAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Withdrawn,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);

        // Act & Assert: 受講生・コーチ・無効な管理者ともに各エンドポイントで403になること
        foreach ([$student, $coach, $inactiveAdmin] as $user) {
            $this->actingAs($user)
                ->post(route('admin.plans.publish', $plan))
                ->assertStatus(403);
            $this->actingAs($user)
                ->post(route('admin.plans.archive', $plan))
                ->assertStatus(403);
            $this->actingAs($user)
                ->post(route('admin.plans.unarchive', $plan))
                ->assertStatus(403);
        }

        // Assert: DBが更新されていないこと
        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'status' => PlanStatus::Draft->value,
        ]);
    }

    public function test_下書きから公開中に遷移できる(): void
    {
        // Arrange: 管理者と下書きステータスのプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);

        // Act: 公開エンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.plans.publish', $plan));

        // Assert: 詳細画面へリダイレクトし、公開中ステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを公開しました。');

        $plan->refresh();
        $this->assertSame(PlanStatus::Published, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_公開中からアーカイブに遷移できる(): void
    {
        // Arrange: 管理者と公開中ステータスのプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Published,
        ]);

        // Act: アーカイブエンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.plans.archive', $plan));

        // Assert: 詳細画面へリダイレクトし、アーカイブステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランをアーカイブしました。');

        $plan->refresh();
        $this->assertSame(PlanStatus::Archived, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_アーカイブから下書きに戻せる(): void
    {
        // Arrange: 管理者とアーカイブステータスのプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Archived,
        ]);

        // Act: 下書き戻しエンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.plans.unarchive', $plan));

        // Assert: 詳細画面へリダイレクトし、下書きステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを下書きに戻しました。');

        $plan->refresh();
        $this->assertSame(PlanStatus::Draft, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_不正な公開遷移で409が返る(): void
    {
        // Arrange: 管理者と、下書き以外のプラン（公開中・アーカイブ）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $publishedPlan = Plan::factory()->create([
            'status' => PlanStatus::Published,
            'updated_by_user_id' => $updater->id,
        ]);
        $archivedPlan = Plan::factory()->create([
            'status' => PlanStatus::Archived,
            'updated_by_user_id' => $updater->id,
        ]);

        // Act & Assert: いずれも409が返り、ステータスと更新者が変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.plans.publish', $publishedPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.plans.publish', $archivedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('plans', [
            'id' => $publishedPlan->id,
            'status' => PlanStatus::Published->value,
            'updated_by_user_id' => $updater->id,
        ]);
        $this->assertDatabaseHas('plans', [
            'id' => $archivedPlan->id,
            'status' => PlanStatus::Archived->value,
            'updated_by_user_id' => $updater->id,
        ]);
    }

    public function test_不正なアーカイブ遷移で409が返る(): void
    {
        // Arrange: 管理者と、公開中以外のプラン（下書き・アーカイブ）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'updated_by_user_id' => $updater->id,
        ]);
        $archivedPlan = Plan::factory()->create([
            'status' => PlanStatus::Archived,
            'updated_by_user_id' => $updater->id,
        ]);

        // Act & Assert: いずれも409が返り、ステータスと更新者が変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.plans.archive', $draftPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.plans.archive', $archivedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('plans', [
            'id' => $draftPlan->id,
            'status' => PlanStatus::Draft->value,
            'updated_by_user_id' => $updater->id,
        ]);
        $this->assertDatabaseHas('plans', [
            'id' => $archivedPlan->id,
            'status' => PlanStatus::Archived->value,
            'updated_by_user_id' => $updater->id,
        ]);
    }

    public function test_不正な下書き戻し遷移で409が返る(): void
    {
        // Arrange: 管理者と、アーカイブ以外のプラン（下書き・公開中）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
            'updated_by_user_id' => $updater->id,
        ]);
        $publishedPlan = Plan::factory()->create([
            'status' => PlanStatus::Published,
            'updated_by_user_id' => $updater->id,
        ]);

        // Act & Assert: いずれも409が返り、ステータスと更新者が変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.plans.unarchive', $draftPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.plans.unarchive', $publishedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('plans', [
            'id' => $draftPlan->id,
            'status' => PlanStatus::Draft->value,
            'updated_by_user_id' => $updater->id,
        ]);
        $this->assertDatabaseHas('plans', [
            'id' => $publishedPlan->id,
            'status' => PlanStatus::Published->value,
            'updated_by_user_id' => $updater->id,
        ]);
    }

    public function test_存在しない_i_d指定時に404が返る(): void
    {
        // Arrange: 管理者ユーザーと存在しないIDを用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $nonExistentId = 999999;

        // Act & Assert: 各状態遷移エンドポイントで404が返ること
        $this->actingAs($admin)
            ->post(route('admin.plans.publish', ['plan' => $nonExistentId]))
            ->assertStatus(404);
        $this->actingAs($admin)
            ->post(route('admin.plans.archive', ['plan' => $nonExistentId]))
            ->assertStatus(404);
        $this->actingAs($admin)
            ->post(route('admin.plans.unarchive', ['plan' => $nonExistentId]))
            ->assertStatus(404);
    }
}
