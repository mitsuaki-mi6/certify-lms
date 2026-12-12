<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者向け面談パック詳細（GET /admin/meeting-packs/{plan}）の検証。
 * 認証・認可、ステータス別表示と操作ボタン制御、基本情報・メタ情報、購入履歴（直近20件）を確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが詳細画面でログイン画面へリダイレクトされる(): void
    {
        // Arrange: 対象となる面談パックを作成
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 未認証状態で詳細画面へアクセス
        $response = $this->get(route('admin.meeting-packs.show', $plan));

        // Assert: ログイン画面へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_受講生・コーチが詳細画面で403になり_d_bが更新されない(): void
    {
        // Arrange: 受講生・コーチと対象面談パックを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '認可確認用パック',
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 受講生およびコーチで詳細画面へアクセス
        $studentResponse = $this->actingAs($student)->get(route('admin.meeting-packs.show', $plan));
        $coachResponse = $this->actingAs($coach)->get(route('admin.meeting-packs.show', $plan));

        // Assert: どちらも403になり、DBが更新されていないこと
        $studentResponse->assertStatus(403);
        $coachResponse->assertStatus(403);
        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'name' => '認可確認用パック',
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_下書きパックの詳細画面と操作ボタンが表示される(): void
    {
        // Arrange: 管理者と下書きステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '下書き面談パック',
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $plan));

        // Assert: 下書きバッジ・公開・削除ボタンが表示され、アーカイブ/下書きへ戻すボタンは表示されないこと
        $response->assertOk();
        $response->assertSee($plan->name);
        $response->assertSee('下書き');
        $response->assertSee('公開する');
        $response->assertSee('削除');
        $response->assertDontSee('下書きへ戻す');
    }

    public function test_公開中パックの詳細画面と操作ボタンが表示される(): void
    {
        // Arrange: 管理者と公開中ステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '公開中面談パック',
            'status' => MeetingPackStatus::Published,
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $plan));

        // Assert: 公開中バッジ・アーカイブボタンが表示され、公開するボタンは表示されないこと
        $response->assertOk();
        $response->assertSee($plan->name);
        $response->assertSee('公開中');
        $response->assertSee('アーカイブ');
        $response->assertDontSee('公開する');
    }

    public function test_アーカイブパックの詳細画面と操作ボタンが表示される(): void
    {
        // Arrange: 管理者とアーカイブステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => 'アーカイブ面談パック',
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $plan));

        // Assert: アーカイブバッジ・下書きへ戻す・削除ボタンが表示され、公開するボタンは表示されないこと
        $response->assertOk();
        $response->assertSee($plan->name);
        $response->assertSee('アーカイブ');
        $response->assertSee('下書きへ戻す');
        $response->assertSee('削除');
        $response->assertDontSee('公開する');
    }

    public function test_基本情報・作成者更新者メタ情報が表示される(): void
    {
        // Arrange: 作成者・更新者となる管理者と面談パックを作成
        $creator = User::factory()->create([
            'name' => '作成者 太郎',
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'name' => '更新者 花子',
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => 'キャリア相談3回パック',
            'meeting_count' => 3,
            'price' => 15000,
            'status' => MeetingPackStatus::Draft,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);

        // Act: 作成者で詳細画面へアクセス
        $response = $this->actingAs($creator)->get(route('admin.meeting-packs.show', $plan));

        // Assert: 基本情報および作成者・更新者メタ情報が表示されること
        $response->assertOk();
        $response->assertSee('キャリア相談3回パック');
        $response->assertSee('3');
        $response->assertSee('15,000');
        $response->assertSee('作成者 太郎');
        $response->assertSee('更新者 花子');
    }

    public function test_購入履歴_直近20件・購入者情報・新しい順_が表示される(): void
    {
        // Arrange: 管理者、購入者、面談パック、および21件の購入履歴を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $oldestBuyer = User::factory()->create([
            'name' => '最古購入者',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $latestBuyer = User::factory()->create([
            'name' => '最新購入者',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '購入履歴確認パック',
            'status' => MeetingPackStatus::Published,
        ]);

        // 1件目（最も古い決済＝21件目になるため直近20件から外れる想定）
        Payment::factory()->create([
            'meeting_pack_id' => $plan->id,
            'user_id' => $oldestBuyer->id,
            'paid_at' => now()->subDays(30),
        ]);

        // 2件目〜20件目
        for ($i = 2; $i <= 20; $i++) {
            Payment::factory()->create([
                'meeting_pack_id' => $plan->id,
                'user_id' => $oldestBuyer->id,
                'paid_at' => now()->subDays(25 - $i),
            ]);
        }

        // 21件目（最も新しい決済）
        Payment::factory()->create([
            'meeting_pack_id' => $plan->id,
            'user_id' => $latestBuyer->id,
            'paid_at' => now(),
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $plan));

        // Assert: 最新購入者が表示され、20件を超える最も古い決済の購入者は表示されないこと
        $response->assertOk();
        $response->assertSee('最新購入者');
        $response->assertDontSee('最古購入者');
    }
}
