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
 * 管理者向けプラン一覧（GET /admin/plans）の検証。
 * 認証・認可、一覧表示、優先度＋並び順＋作成日時順、検索、ステータス絞り込み、ページネーションを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが一覧画面でログイン画面へリダイレクトされる(): void
    {
        // Arrange: 事前データなし（ゲスト状態）

        // Act: 未認証状態でプラン一覧へアクセス
        $response = $this->get(route('admin.plans.index'));

        // Assert: ログイン画面へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_受講生・コーチ・無効な管理者が一覧画面で403になり_d_bが更新されない(): void
    {
        // Arrange: 受講生・コーチ・無効な管理者と既存プランを作成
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
        ]);

        // Act: 各ユーザーで一覧画面へアクセス
        $studentResponse = $this->actingAs($student)->get(route('admin.plans.index'));
        $coachResponse = $this->actingAs($coach)->get(route('admin.plans.index'));
        $inactiveAdminResponse = $this->actingAs($inactiveAdmin)->get(route('admin.plans.index'));

        // Assert: すべて403になり、DBが更新されていないこと
        $studentResponse->assertStatus(403);
        $coachResponse->assertStatus(403);
        $inactiveAdminResponse->assertStatus(403);
        $this->assertDatabaseCount('plans', 1);
        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'name' => '初期プラン',
            'status' => PlanStatus::Draft->value,
        ]);
    }

    public function test_管理者が一覧画面を表示でき_受講者数集計や関連データが反映される(): void
    {
        // Arrange: 管理者・作成者・更新者・受講者（在籍中＋退会済み）とプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $creator = User::factory()->create(['name' => '作成太郎']);
        $updater = User::factory()->create(['name' => '更新花子']);
        $planA = Plan::factory()->create([
            'name' => 'プランA',
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);
        $planB = Plan::factory()->create(['name' => 'プランB']);

        User::factory()->count(2)->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'plan_id' => $planA->id,
        ]);
        User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
            'plan_id' => $planA->id,
        ]);

        // Act: 管理者で一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        // Assert: 200 OKが返り、退会済み除外の受講者数集計・関連データが反映されること
        $response->assertOk();
        $response->assertSee($planA->name);
        $response->assertSee($planB->name);

        $plans = $response->viewData('plans')->keyBy('id');
        $this->assertSame(2, (int) $plans[$planA->id]->users_count);
        $this->assertSame(0, (int) $plans[$planB->id]->users_count);
        $this->assertTrue($plans[$planA->id]->relationLoaded('createdBy'));
        $this->assertTrue($plans[$planA->id]->relationLoaded('updatedBy'));
    }

    public function test_優先度・並び順_sort_order昇順・作成日時降順_が適用される(): void
    {
        // Arrange: 管理者と status / sort_order / created_at が異なるプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        Plan::factory()->create([
            'name' => 'PLAN_ARCHIVED',
            'status' => PlanStatus::Archived,
            'sort_order' => 1,
            'created_at' => now()->subMinutes(5),
        ]);
        Plan::factory()->create([
            'name' => 'PLAN_DRAFT_ORDER_2',
            'status' => PlanStatus::Draft,
            'sort_order' => 2,
            'created_at' => now()->subMinutes(10),
        ]);
        Plan::factory()->create([
            'name' => 'PLAN_DRAFT_ORDER_1_OLDER',
            'status' => PlanStatus::Draft,
            'sort_order' => 1,
            'created_at' => now()->subHours(2),
        ]);
        Plan::factory()->create([
            'name' => 'PLAN_DRAFT_ORDER_1_NEWER',
            'status' => PlanStatus::Draft,
            'sort_order' => 1,
            'created_at' => now()->subMinute(),
        ]);
        Plan::factory()->create([
            'name' => 'PLAN_PUBLISHED',
            'status' => PlanStatus::Published,
            'sort_order' => 99,
            'created_at' => now()->subHours(3),
        ]);

        // Act: 管理者で一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        // Assert: 公開中→下書き→アーカイブ優先、sort_order 昇順、同一内で created_at 降順に表示されること
        $response->assertOk();
        $response->assertSeeInOrder([
            'PLAN_PUBLISHED',
            'PLAN_DRAFT_ORDER_1_NEWER',
            'PLAN_DRAFT_ORDER_1_OLDER',
            'PLAN_DRAFT_ORDER_2',
            'PLAN_ARCHIVED',
        ]);
    }

    public function test_キーワードで部分一致検索できる(): void
    {
        // Arrange: 管理者と検索対象・対象外のプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $target = Plan::factory()->create(['name' => 'スタンダードプラン']);
        $other = Plan::factory()->create(['name' => 'ライトコース']);

        // Act: キーワードを指定して一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'keyword' => 'プラン',
        ]));

        // Assert: 対象のみ表示され、対象外は表示されないこと
        $response->assertOk();
        $response->assertSee($target->name);
        $response->assertDontSee($other->name);
    }

    public function test_ステータスで絞り込みできる(): void
    {
        // Arrange: 管理者と各ステータスのプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = Plan::factory()->create([
            'name' => '下書きプラン',
            'status' => PlanStatus::Draft,
        ]);
        $publishedPlan = Plan::factory()->create([
            'name' => '公開中プラン',
            'status' => PlanStatus::Published,
        ]);
        $archivedPlan = Plan::factory()->create([
            'name' => 'アーカイブプラン',
            'status' => PlanStatus::Archived,
        ]);

        // Act: 公開中ステータスで絞り込み
        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'status' => PlanStatus::Published->value,
        ]));

        // Assert: 公開中プランのみ表示されること
        $response->assertOk();
        $response->assertSee($publishedPlan->name);
        $response->assertDontSee($draftPlan->name);
        $response->assertDontSee($archivedPlan->name);
    }

    public function test_不正なステータス値でバリデーションエラーになりリダイレクトされる(): void
    {
        // Arrange: 管理者とプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        Plan::factory()->create(['name' => '下書きプラン', 'status' => PlanStatus::Draft]);

        // Act: 不正なステータス値で一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'status' => 'invalid_status',
        ]));

        // Assert: 302 リダイレクトとなり status にバリデーションエラーが出ること
        $response->assertStatus(302);
        $response->assertSessionHasErrors('status');
    }

    public function test_21件以上で2ページ目に遷移できる_1ページ20件(): void
    {
        // Arrange: 管理者と21件のプランを作成（1ページ20件なので2ページ目に1件表示）
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        for ($i = 1; $i <= 20; $i++) {
            Plan::factory()->create([
                'name' => sprintf('PAGE1_PLAN_%02d', $i),
                'status' => PlanStatus::Draft,
                'sort_order' => $i,
            ]);
        }
        $page2Plan = Plan::factory()->create([
            'name' => 'PAGE2_PLAN_21',
            'status' => PlanStatus::Draft,
            'sort_order' => 21,
        ]);

        // Act: 2ページ目へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'page' => 2,
        ]));

        // Assert: 21件目のデータが表示され、1ページ目の先頭データは表示されないこと
        $response->assertOk();
        $response->assertSee($page2Plan->name);
        $response->assertDontSee('PAGE1_PLAN_01');
    }

    public function test_ページネーション遷移時に検索条件が維持される(): void
    {
        // Arrange: 管理者と条件一致21件・条件不一致1件を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        for ($i = 1; $i <= 21; $i++) {
            Plan::factory()->create([
                'name' => sprintf('FILTERED_PLAN_%02d', $i),
                'status' => PlanStatus::Published,
                'sort_order' => $i,
            ]);
        }
        Plan::factory()->create([
            'name' => 'EXCLUDED_DRAFT_PLAN',
            'status' => PlanStatus::Draft,
            'sort_order' => 99,
        ]);

        // Act: 検索・ステータス絞り込み付きで2ページ目へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.index', [
            'keyword' => 'FILTERED_PLAN',
            'status' => PlanStatus::Published->value,
            'page' => 2,
        ]));

        // Assert: 2ページ目の対象が表示され、クエリ条件が維持されること
        $response->assertOk();
        $response->assertSee('FILTERED_PLAN_21');
        $response->assertDontSee('EXCLUDED_DRAFT_PLAN');
        $response->assertSee('keyword=FILTERED_PLAN', false);
        $response->assertSee('status='.PlanStatus::Published->value, false);
    }
}
