<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者向けプラン CRUD（create/store/edit/update/destroy）の検証。
 * 認証・認可、登録・更新・削除、存在しないIDの404、削除ガード（409）を確認する。
 */
class CrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーがcrud画面や処理でログインへリダイレクトされる(): void
    {
        // Arrange: 既存プランを作成
        $plan = Plan::factory()->create(['status' => PlanStatus::Draft]);

        // Act: 未認証状態で各エンドポイントへアクセス
        $createResponse = $this->get(route('admin.plans.create'));
        $storeResponse = $this->post(route('admin.plans.store'), [
            'name' => '未認証プラン',
            'duration_days' => 30,
            'default_meeting_quota' => 2,
        ]);
        $editResponse = $this->get(route('admin.plans.edit', $plan));
        $updateResponse = $this->put(route('admin.plans.update', $plan), [
            'name' => '更新不可プラン',
            'duration_days' => 60,
            'default_meeting_quota' => 4,
        ]);
        $destroyResponse = $this->delete(route('admin.plans.destroy', $plan));

        // Assert: すべてログイン画面へリダイレクトされること
        foreach ([$createResponse, $storeResponse, $editResponse, $updateResponse, $destroyResponse] as $response) {
            $response->assertStatus(302);
            $response->assertRedirect('/login');
        }
    }

    public function test_受講生・コーチ・無効な管理者がcrudで403になり_d_bが更新されない(): void
    {
        // Arrange: 各ロールのユーザーと既存プランを作成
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
            'name' => '初期プラン',
            'status' => PlanStatus::Draft,
            'duration_days' => 30,
            'default_meeting_quota' => 2,
            'sort_order' => 1,
        ]);

        // Act & Assert: 各ユーザーで作成画面・登録・編集画面・更新・削除が403になること
        foreach ([$student, $coach, $inactiveAdmin] as $actor) {
            $this->actingAs($actor)->get(route('admin.plans.create'))->assertStatus(403);
            $this->actingAs($actor)->post(route('admin.plans.store'), [
                'name' => '不正作成プラン',
                'duration_days' => 30,
                'default_meeting_quota' => 2,
            ])->assertStatus(403);
            $this->actingAs($actor)->get(route('admin.plans.edit', $plan))->assertStatus(403);
            $this->actingAs($actor)->put(route('admin.plans.update', $plan), [
                'name' => '不正更新プラン',
                'duration_days' => 90,
                'default_meeting_quota' => 5,
            ])->assertStatus(403);
            $this->actingAs($actor)->delete(route('admin.plans.destroy', $plan))->assertStatus(403);
        }

        $this->assertDatabaseCount('plans', 1);
        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'name' => '初期プラン',
            'duration_days' => 30,
            'default_meeting_quota' => 2,
            'sort_order' => 1,
        ]);
    }

    public function test_管理者が新規作成画面を表示できる(): void
    {
        // Arrange: 管理者を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 新規作成画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.create'));

        // Assert: 200 OK が返ること
        $response->assertOk();
        $response->assertSee(route('admin.plans.store'), false);
    }

    public function test_管理者がプランを新規作成でき_下書き・作成者・更新者が記録される(): void
    {
        // Arrange: 管理者を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act: プランを新規登録（sort_order 空文字時は 0 に正規化）
        $response = $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => '新規スタンダードプラン',
            'description' => '基礎から学ぶプラン',
            'duration_days' => 120,
            'default_meeting_quota' => 8,
            'sort_order' => '',
        ]);

        // Assert: 一覧へリダイレクトし、下書き・作成者・更新者が記録されること
        $response->assertStatus(302);
        $response->assertRedirect(route('admin.plans.index'));
        $response->assertSessionHas('success', 'プランを下書きとして作成しました。');

        $this->assertDatabaseHas('plans', [
            'name' => '新規スタンダードプラン',
            'description' => '基礎から学ぶプラン',
            'duration_days' => 120,
            'default_meeting_quota' => 8,
            'status' => PlanStatus::Draft->value,
            'sort_order' => 0,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);
    }

    public function test_管理者が編集画面を表示でき_ステータス変更欄がない(): void
    {
        // Arrange: 管理者とプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'name' => '編集対象プラン',
            'status' => PlanStatus::Published,
        ]);

        // Act: 編集画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.edit', $plan));

        // Assert: 200 OK が返り、対象プラン名が表示されステータス変更欄がないこと
        $response->assertOk();
        $response->assertSee('編集対象プラン');
        $response->assertDontSee('name="status"', false);
    }

    public function test_管理者がプランを更新でき_ステータスは維持され最終更新者が記録される(): void
    {
        // Arrange: 作成者と更新者（管理者）、公開中プランを作成
        $creator = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'name' => '旧プラン名',
            'description' => '旧説明',
            'duration_days' => 60,
            'default_meeting_quota' => 3,
            'status' => PlanStatus::Published,
            'sort_order' => 10,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);

        // Act: プランを更新
        $response = $this->actingAs($updater)->put(route('admin.plans.update', $plan), [
            'name' => '新プラン名',
            'description' => '新説明',
            'duration_days' => 180,
            'default_meeting_quota' => 12,
            'sort_order' => 5,
        ]);

        // Assert: 詳細へリダイレクトし、status は維持され updated_by_user_id が更新されること
        $response->assertStatus(302);
        $response->assertRedirect(route('admin.plans.show', $plan));
        $response->assertSessionHas('success', 'プランを更新しました。');

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'name' => '新プラン名',
            'description' => '新説明',
            'duration_days' => 180,
            'default_meeting_quota' => 12,
            'status' => PlanStatus::Published->value,
            'sort_order' => 5,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);
    }

    public function test_下書きかつ未紐づきのプランを削除できる(): void
    {
        // Arrange: 管理者と削除可能な下書きプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);

        // Act: 削除を実行
        $response = $this->actingAs($admin)->delete(route('admin.plans.destroy', $plan));

        // Assert: 一覧へリダイレクトし、物理削除されること
        $response->assertStatus(302);
        $response->assertRedirect(route('admin.plans.index'));
        $response->assertSessionHas('success', 'プランを削除しました。');
        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_公開中・アーカイブ済みプランは削除できず409になる(): void
    {
        // Arrange: 管理者と公開中・アーカイブ済みプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $publishedPlan = Plan::factory()->create(['status' => PlanStatus::Published]);
        $archivedPlan = Plan::factory()->create(['status' => PlanStatus::Archived]);

        // Act & Assert: どちらも 409 となり削除されないこと
        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $publishedPlan))->assertStatus(409);
        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $archivedPlan))->assertStatus(409);

        $this->assertDatabaseHas('plans', ['id' => $publishedPlan->id]);
        $this->assertDatabaseHas('plans', ['id' => $archivedPlan->id]);
    }

    public function test_受講者紐づきありのプランは削除できず409になる(): void
    {
        // Arrange: 管理者・下書きプラン・紐づく受講生を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create(['status' => PlanStatus::Draft]);
        User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'plan_id' => $plan->id,
        ]);

        // Act: 削除を実行
        $response = $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan));

        // Assert: 409 となり削除されないこと
        $response->assertStatus(409);
        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_利用履歴紐づきありのプランは削除できず409になる(): void
    {
        // Arrange: 管理者・下書きプラン・利用履歴を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create(['status' => PlanStatus::Draft]);
        UserPlanLog::factory()->create([
            'plan_id' => $plan->id,
        ]);

        // Act: 削除を実行
        $response = $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan));

        // Assert: 409 となり削除されないこと
        $response->assertStatus(409);
        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_存在しないid指定時に404が返る(): void
    {
        // Arrange: 管理者ユーザーと存在しない ULID を用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $nonExistentId = '01j00000000000000000000000';

        // Act & Assert: 存在しないIDで詳細・編集・更新・削除へアクセスすると 404 になること
        $this->actingAs($admin)->get(route('admin.plans.show', ['plan' => $nonExistentId]))->assertStatus(404);
        $this->actingAs($admin)->get(route('admin.plans.edit', ['plan' => $nonExistentId]))->assertStatus(404);
        $this->actingAs($admin)->put(route('admin.plans.update', ['plan' => $nonExistentId]), [
            'name' => '存在しない更新',
            'duration_days' => 30,
            'default_meeting_quota' => 1,
        ])->assertStatus(404);
        $this->actingAs($admin)->delete(route('admin.plans.destroy', ['plan' => $nonExistentId]))->assertStatus(404);
    }
}
