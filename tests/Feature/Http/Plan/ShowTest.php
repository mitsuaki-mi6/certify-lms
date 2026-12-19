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
 * 管理者向けプラン詳細（GET /admin/plans/{plan}）の検証。
 * 認証・認可、404、表示内容、ステータス・紐づきに応じた操作ボタン制御を確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが詳細画面でログインへリダイレクトされる(): void
    {
        // Arrange: プランを作成
        $plan = Plan::factory()->create();

        // Act: 未認証状態で詳細画面へアクセス
        $response = $this->get(route('admin.plans.show', $plan));

        // Assert: ログイン画面へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_受講生・コーチ・無効な管理者が詳細画面で403になり_d_bが更新されない(): void
    {
        // Arrange: 各ロールのユーザーとプランを作成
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
            'name' => '対象プラン',
            'status' => PlanStatus::Draft,
        ]);

        // Act: 各ユーザーで詳細画面へアクセス
        $studentResponse = $this->actingAs($student)->get(route('admin.plans.show', $plan));
        $coachResponse = $this->actingAs($coach)->get(route('admin.plans.show', $plan));
        $inactiveAdminResponse = $this->actingAs($inactiveAdmin)->get(route('admin.plans.show', $plan));

        // Assert: すべて403になり、DBが更新されていないこと
        $studentResponse->assertStatus(403);
        $coachResponse->assertStatus(403);
        $inactiveAdminResponse->assertStatus(403);
        $this->assertDatabaseCount('plans', 1);
        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'name' => '対象プラン',
            'status' => PlanStatus::Draft->value,
        ]);
    }

    public function test_存在しないプランidで404となる(): void
    {
        // Arrange: 管理者を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 存在しないIDで詳細画面へアクセス
        $response = $this->actingAs($admin)->get('/admin/plans/999999');

        // Assert: 404が返ること
        $response->assertNotFound();
    }

    public function test_管理者がプラン詳細画面を表示できる(): void
    {
        // Arrange: 管理者とプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'name' => 'ベーシックプラン',
            'status' => PlanStatus::Draft,
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: 200 OKが返り、プラン名が表示されること
        $response->assertOk();
        $response->assertSee('ベーシックプラン');
    }

    public function test_ステータスバッジ・基本情報・数値サマリ・メタ情報が表示される(): void
    {
        // Arrange: 管理者・作成者・更新者とプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $creator = User::factory()->create(['name' => '作成太郎']);
        $updater = User::factory()->create(['name' => '更新花子']);

        $plan = Plan::factory()->create([
            'name' => 'プロプラン',
            'description' => '集中サポート付きプラン',
            'status' => PlanStatus::Published,
            'duration_days' => 90,
            'default_meeting_quota' => 6,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
            'created_at' => now()->setDateTime(2026, 12, 1, 10, 30),
            'updated_at' => now()->setDateTime(2026, 12, 10, 15, 45),
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: バッジ・基本情報・数値サマリ・メタ情報が表示されること
        $response->assertOk();
        $response->assertSee('公開中');
        $response->assertSee('プロプラン');
        $response->assertSee('集中サポート付きプラン');
        $response->assertSee('90');
        $response->assertSee('6');
        $response->assertSee('作成太郎');
        $response->assertSee('更新花子');
        $response->assertSee('2026-12-01 10:30');
        $response->assertSee('2026-12-10 15:45');
    }

    public function test_紐づく受講者一覧が表示され_退会済みユーザーが除外される(): void
    {
        // Arrange: 管理者・プラン・在籍中受講者・退会済みユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create(['name' => '受講者ありプラン']);
        $student = User::factory()->create([
            'name' => '山田受講生',
            'email' => 'yamada@example.com',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'plan_id' => $plan->id,
            'plan_expires_at' => now()->setDate(2027, 3, 31),
            'max_meetings' => 4,
        ]);
        $withdrawnUser = User::factory()->create([
            'name' => '退会済み太郎',
            'email' => 'withdrawn@example.com',
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
            'plan_id' => $plan->id,
            'plan_expires_at' => now()->setDate(2027, 3, 31),
            'max_meetings' => 2,
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: 在籍中受講者のみ表示され、退会済みユーザーは除外されて受講者数が1になること
        $response->assertOk();
        $response->assertSee($student->name);
        $response->assertSee($student->email);
        $response->assertSee('2027-03-31');
        $response->assertSee('4');
        $response->assertDontSee($withdrawnUser->name);
        $response->assertDontSee($withdrawnUser->email);

        $viewPlan = $response->viewData('plan');
        $this->assertSame(1, $viewPlan->users->count());
        $this->assertSame(1, (int) $viewPlan->users_count);
    }

    public function test_下書きかつ未紐づきの場合は公開する・削除ボタンが表示される(): void
    {
        // Arrange: 管理者と未紐づきの下書きプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: 編集・公開する・削除が表示され、アーカイブ・下書きへ戻すは非表示であること
        $response->assertOk();
        $response->assertSee('編集');
        $response->assertSee('公開する');
        $response->assertSee('削除');
        $response->assertSee(route('admin.plans.destroy', $plan), false);
        $response->assertDontSee(route('admin.plans.archive', $plan), false);
        $response->assertDontSee('下書きへ戻す');
    }

    public function test_下書きで紐づきありの場合は受講者数が反映され_画面表示が崩れない(): void
    {
        // Arrange: 管理者・受講者紐づきありの下書きプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Draft,
        ]);
        User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'plan_id' => $plan->id,
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: 200 OK で受講者数が 1 として反映されること（削除可否は DestroyAction の 409 で担保）
        $response->assertOk();
        $viewPlan = $response->viewData('plan');
        $this->assertSame(1, (int) $viewPlan->users_count);
    }

    public function test_公開中の場合はアーカイブボタンが表示され公開する・下書きへ戻すは非表示になる(): void
    {
        // Arrange: 管理者と公開中プランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Published,
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: アーカイブが表示され、公開する・下書きへ戻すは非表示であること
        $response->assertOk();
        $response->assertSee('アーカイブ');
        $response->assertDontSee('公開する');
        $response->assertDontSee('下書きへ戻す');
    }

    public function test_アーカイブ済みの場合は下書きへ戻すボタンが表示される(): void
    {
        // Arrange: 管理者とアーカイブ済みプランを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = Plan::factory()->create([
            'status' => PlanStatus::Archived,
        ]);

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        // Assert: バッジの「アーカイブ」は表示されつつ、アーカイブ操作フォームと公開は非表示であること
        $response->assertOk();
        $response->assertSee('アーカイブ');
        $response->assertSee('下書きへ戻す');
        $response->assertDontSee('公開する');
        $response->assertDontSee(route('admin.plans.archive', $plan), false);
    }
}
