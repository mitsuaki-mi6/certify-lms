<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者向け面談パック一覧（GET /admin/meeting-packs）の検証。
 * 認証・認可、一覧表示、並び順、検索、ステータス絞り込み、ページネーションを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが一覧画面でログイン画面へリダイレクトされる(): void
    {
        // Arrange: 事前データなし（ゲスト状態）

        // Act: 未認証状態で面談パック一覧へアクセス
        $response = $this->get(route('admin.meeting-packs.index'));

        // Assert: ログイン画面へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_受講生・コーチが一覧画面で403になり_d_bが更新されない(): void
    {
        // Arrange: 受講生・コーチと既存面談パックを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $pack = MeetingPack::factory()->create([
            'name' => '初期面談パック',
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 受講生およびコーチで一覧画面へアクセス
        $studentResponse = $this->actingAs($student)->get(route('admin.meeting-packs.index'));
        $coachResponse = $this->actingAs($coach)->get(route('admin.meeting-packs.index'));

        // Assert: どちらも403になり、DBが更新されていないこと
        $studentResponse->assertStatus(403);
        $coachResponse->assertStatus(403);
        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $pack->id,
            'name' => '初期面談パック',
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_管理者が一覧画面を表示できる(): void
    {
        // Arrange: 管理者と複数の面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $packA = MeetingPack::factory()->create(['name' => '面談パックA']);
        $packB = MeetingPack::factory()->create(['name' => '面談パックB']);

        // Act: 管理者で一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        // Assert: 200 OKが返り、面談パックが表示されること
        $response->assertOk();
        $response->assertSee($packA->name);
        $response->assertSee($packB->name);
    }

    public function test_並び順_sort_order昇順・作成日時降順_が適用される(): void
    {
        // Arrange: 管理者と sort_order / created_at が異なる面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        MeetingPack::factory()->create([
            'name' => 'PACK_ORDER_2',
            'sort_order' => 2,
            'created_at' => now()->subMinutes(10),
        ]);
        MeetingPack::factory()->create([
            'name' => 'PACK_ORDER_1',
            'sort_order' => 1,
            'created_at' => now()->subMinutes(20),
        ]);
        MeetingPack::factory()->create([
            'name' => 'PACK_SAME_ORDER_OLDER',
            'sort_order' => 5,
            'created_at' => now()->subHours(2),
        ]);
        MeetingPack::factory()->create([
            'name' => 'PACK_SAME_ORDER_NEWER',
            'sort_order' => 5,
            'created_at' => now()->subMinute(),
        ]);

        // Act: 管理者で一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        // Assert: sort_order 昇順・同一 sort_order 内で created_at 降順に表示されること
        $response->assertOk();
        $response->assertSeeInOrder([
            'PACK_ORDER_1',
            'PACK_ORDER_2',
            'PACK_SAME_ORDER_NEWER',
            'PACK_SAME_ORDER_OLDER',
        ]);
    }

    public function test_キーワードで部分一致検索できる(): void
    {
        // Arrange: 管理者と検索対象・対象外の面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $target = MeetingPack::factory()->create(['name' => 'キャリア面談3回パック']);
        $other = MeetingPack::factory()->create(['name' => '技術相談5回パック']);

        // Act: キーワードを指定して一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'keyword' => 'キャリア',
        ]));

        // Assert: 対象のみ表示され、対象外は表示されないこと
        $response->assertOk();
        $response->assertSee($target->name);
        $response->assertDontSee($other->name);
    }

    public function test_ステータスで絞り込みできる(): void
    {
        // Arrange: 管理者と各ステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPack = MeetingPack::factory()->create([
            'name' => '下書きパック',
            'status' => MeetingPackStatus::Draft,
        ]);
        $publishedPack = MeetingPack::factory()->create([
            'name' => '公開中パック',
            'status' => MeetingPackStatus::Published,
        ]);
        $archivedPack = MeetingPack::factory()->create([
            'name' => 'アーカイブパック',
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act: 公開中ステータスで絞り込み
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'status' => MeetingPackStatus::Published->value,
        ]));

        // Assert: 公開中パックのみ表示されること
        $response->assertOk();
        $response->assertSee($publishedPack->name);
        $response->assertDontSee($draftPack->name);
        $response->assertDontSee($archivedPack->name);
    }

    public function test_21件以上で2ページ目に遷移できる_1ページ20件(): void
    {
        // Arrange: 管理者と21件の面談パックを作成（1ページ20件なので2ページ目に1件表示）
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        for ($i = 1; $i <= 20; $i++) {
            MeetingPack::factory()->create([
                'name' => sprintf('PAGE1_PACK_%02d', $i),
                'sort_order' => $i,
            ]);
        }
        $page2Pack = MeetingPack::factory()->create([
            'name' => 'PAGE2_PACK_21',
            'sort_order' => 21,
        ]);

        // Act: 2ページ目へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'page' => 2,
        ]));

        // Assert: 21件目のデータが表示され、1ページ目の先頭データは表示されないこと
        $response->assertOk();
        $response->assertSee($page2Pack->name);
        $response->assertDontSee('PAGE1_PACK_01');
    }

    public function test_ページネーション遷移時に検索条件が維持される(): void
    {
        // Arrange: 管理者と条件一致21件・条件不一致1件を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        for ($i = 1; $i <= 21; $i++) {
            MeetingPack::factory()->create([
                'name' => sprintf('FILTERED_PACK_%02d', $i),
                'status' => MeetingPackStatus::Published,
                'sort_order' => $i,
            ]);
        }
        MeetingPack::factory()->create([
            'name' => 'EXCLUDED_DRAFT_PACK',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 99,
        ]);

        // Act: 検索・ステータス絞り込み付きで2ページ目へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', [
            'keyword' => 'FILTERED_PACK',
            'status' => MeetingPackStatus::Published->value,
            'page' => 2,
        ]));

        // Assert: 2ページ目の対象が表示され、クエリ条件が維持されること
        $response->assertOk();
        $response->assertSee('FILTERED_PACK_21');
        $response->assertDontSee('EXCLUDED_DRAFT_PACK');
        $response->assertSee('keyword=FILTERED_PACK', false);
        $response->assertSee('status='.MeetingPackStatus::Published->value, false);
    }
}
