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
 * 管理者向け面談パック CRUD（create / store / edit / update / destroy）の検証。
 * 認証・認可、画面表示、登録と正規化、更新とステータス維持、削除と409ガード、存在しないIDの404を確認する。
 */
class CrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが作成・編集画面でログイン画面へリダイレクトされる(): void
    {
        // Arrange: 編集対象となる面談パックを作成
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 未認証状態で新規作成画面および編集画面へアクセス
        $createResponse = $this->get(route('admin.meeting-packs.create'));
        $editResponse = $this->get(route('admin.meeting-packs.edit', $plan));

        // Assert: どちらもログイン画面へリダイレクトされること
        $createResponse->assertStatus(302);
        $createResponse->assertRedirect('/login');
        $editResponse->assertStatus(302);
        $editResponse->assertRedirect('/login');
    }

    public function test_未認証ユーザーが登録・更新・削除でログイン画面へリダイレクトされ_d_bが更新されない(): void
    {
        // Arrange: 既存面談パックと登録・更新用ペイロードを用意
        $plan = MeetingPack::factory()->create([
            'name' => '既存パック',
            'description' => '既存説明',
            'meeting_count' => 2,
            'price' => 10000,
            'stripe_price_id' => 'price_existing',
            'sort_order' => 1,
            'status' => MeetingPackStatus::Draft,
        ]);
        $planChangeData = [
            'name' => '未認証変更パック',
            'description' => '変更説明',
            'meeting_count' => 4,
            'price' => 20000,
            'stripe_price_id' => 'price_changed',
            'sort_order' => 2,
        ];

        // Act: 未認証状態で登録・更新・削除リクエストを送信
        $storeResponse = $this->post(route('admin.meeting-packs.store'), $planChangeData);
        $updateResponse = $this->patch(route('admin.meeting-packs.update', $plan), $planChangeData);
        $deleteResponse = $this->delete(route('admin.meeting-packs.destroy', $plan));

        // Assert: すべてログイン画面へリダイレクトされ、DBが更新されていないこと
        $storeResponse->assertStatus(302);
        $storeResponse->assertRedirect('/login');
        $updateResponse->assertStatus(302);
        $updateResponse->assertRedirect('/login');
        $deleteResponse->assertStatus(302);
        $deleteResponse->assertRedirect('/login');

        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'name' => '既存パック',
            'description' => '既存説明',
            'meeting_count' => 2,
            'price' => 10000,
            'stripe_price_id' => 'price_existing',
            'sort_order' => 1,
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_受講生・コーチが作成・登録・編集・更新・削除で403になり_d_bが更新されない(): void
    {
        // Arrange: 受講生・コーチ、既存面談パック、送信ペイロードを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '保護対象パック',
            'description' => '元の説明',
            'meeting_count' => 3,
            'price' => 15000,
            'stripe_price_id' => 'price_protected',
            'sort_order' => 5,
            'status' => MeetingPackStatus::Draft,
        ]);
        $planChangeData = [
            'name' => '不正更新パック',
            'description' => '不正説明',
            'meeting_count' => 6,
            'price' => 30000,
            'stripe_price_id' => 'price_hack',
            'sort_order' => 9,
        ];

        // Act: 受講生およびコーチで create / store / edit / update / destroy を実行
        $studentCreate = $this->actingAs($student)->get(route('admin.meeting-packs.create'));
        $studentStore = $this->actingAs($student)->post(route('admin.meeting-packs.store'), $planChangeData);
        $studentEdit = $this->actingAs($student)->get(route('admin.meeting-packs.edit', $plan));
        $studentUpdate = $this->actingAs($student)->patch(route('admin.meeting-packs.update', $plan), $planChangeData);
        $studentDestroy = $this->actingAs($student)->delete(route('admin.meeting-packs.destroy', $plan));

        $coachCreate = $this->actingAs($coach)->get(route('admin.meeting-packs.create'));
        $coachStore = $this->actingAs($coach)->post(route('admin.meeting-packs.store'), $planChangeData);
        $coachEdit = $this->actingAs($coach)->get(route('admin.meeting-packs.edit', $plan));
        $coachUpdate = $this->actingAs($coach)->patch(route('admin.meeting-packs.update', $plan), $planChangeData);
        $coachDestroy = $this->actingAs($coach)->delete(route('admin.meeting-packs.destroy', $plan));

        // Assert: すべて403になり、DBが更新されていないこと
        $studentCreate->assertStatus(403);
        $studentStore->assertStatus(403);
        $studentEdit->assertStatus(403);
        $studentUpdate->assertStatus(403);
        $studentDestroy->assertStatus(403);

        $coachCreate->assertStatus(403);
        $coachStore->assertStatus(403);
        $coachEdit->assertStatus(403);
        $coachUpdate->assertStatus(403);
        $coachDestroy->assertStatus(403);

        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'name' => '保護対象パック',
            'description' => '元の説明',
            'meeting_count' => 3,
            'price' => 15000,
            'stripe_price_id' => 'price_protected',
            'sort_order' => 5,
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_新規作成画面が表示される(): void
    {
        // Arrange: 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 管理者で新規作成画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.create'));

        // Assert: 200 OKが返り、登録先URLが含まれること
        $response->assertOk();
        $response->assertSee(route('admin.meeting-packs.store'), false);
    }

    public function test_下書きとして新規作成できる(): void
    {
        // Arrange: 管理者ユーザーと登録用入力値を用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $planChangeData = [
            'name' => 'キャリア相談3回パック',
            'description' => 'キャリア相談を3回行えるパックです。',
            'meeting_count' => 3,
            'price' => 15000,
            'stripe_price_id' => 'price_career_3',
            'sort_order' => 10,
        ];

        // Act: 管理者で新規作成リクエストを送信
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $planChangeData);

        // Assert: 一覧へリダイレクトし、下書きステータスでDB保存されること
        $response->assertRedirect(route('admin.meeting-packs.index'));
        $response->assertSessionHas('success', '面談パックを下書きとして作成しました。');
        $this->assertDatabaseHas('meeting_packs', [
            'name' => 'キャリア相談3回パック',
            'description' => 'キャリア相談を3回行えるパックです。',
            'meeting_count' => 3,
            'price' => 15000,
            'stripe_price_id' => 'price_career_3',
            'sort_order' => 10,
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_新規作成時に空文字・デフォルト値・作成者更新者_i_dが設定される(): void
    {
        // Arrange: 管理者ユーザーと空文字・未指定項目を含む入力値を用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $planChangeData = [
            'name' => '正規化確認パック',
            'description' => '',
            'meeting_count' => 1,
            'price' => 0,
            'stripe_price_id' => '',
        ];

        // Act: 管理者で新規作成リクエストを送信
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $planChangeData);

        // Assert: 空文字がnull、未指定sort_orderが0、作成者/更新者IDが管理者IDで保存されること
        $response->assertRedirect(route('admin.meeting-packs.index'));

        $created = MeetingPack::query()->where('name', '正規化確認パック')->first();
        $this->assertNotNull($created);
        $this->assertSame(MeetingPackStatus::Draft, $created->status);
        $this->assertNull($created->description);
        $this->assertNull($created->stripe_price_id);
        $this->assertSame(0, $created->sort_order);
        $this->assertSame($admin->id, $created->created_by_user_id);
        $this->assertSame($admin->id, $created->updated_by_user_id);
    }

    public function test_編集画面が表示されステータス変更欄がない(): void
    {
        // Arrange: 管理者と編集対象の面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '編集対象パック',
            'status' => MeetingPackStatus::Published,
        ]);

        // Act: 管理者で編集画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.edit', $plan));

        // Assert: 200 OKが返り、パック名が表示され、ステータス変更セレクト欄がないこと
        $response->assertOk();
        $response->assertSee($plan->name);
        $response->assertDontSee('name="status"', false);
    }

    public function test_基本情報を更新できステータスは変わらない(): void
    {
        // Arrange: 作成者（別管理者）と更新者となる管理者、公開中パックを作成
        $creator = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $updater = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'name' => '更新前パック',
            'description' => '更新前説明',
            'meeting_count' => 2,
            'price' => 12000,
            'stripe_price_id' => 'price_old',
            'sort_order' => 3,
            'status' => MeetingPackStatus::Published,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);
        $updatePlanChangeData = [
            'name' => '更新後パック',
            'description' => '',
            'meeting_count' => 6,
            'price' => 30000,
            'stripe_price_id' => 'price_new',
            'sort_order' => 8,
        ];

        // Act: 更新者となる管理者で更新リクエストを送信
        $response = $this->actingAs($updater)->patch(route('admin.meeting-packs.update', $plan), $updatePlanChangeData);

        // Assert: 詳細画面へリダイレクトし、基本情報が更新されステータス（Published）が変わらないこと
        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $response->assertSessionHas('success', '面談パックを更新しました。');

        $plan->refresh();
        $this->assertSame('更新後パック', $plan->name);
        $this->assertNull($plan->description);
        $this->assertSame(6, $plan->meeting_count);
        $this->assertSame(30000, $plan->price);
        $this->assertSame('price_new', $plan->stripe_price_id);
        $this->assertSame(8, $plan->sort_order);
        $this->assertSame(MeetingPackStatus::Published, $plan->status);
        $this->assertSame($creator->id, $plan->created_by_user_id);
        $this->assertSame($updater->id, $plan->updated_by_user_id);
    }

    public function test_下書きとアーカイブを削除できる(): void
    {
        // Arrange: 管理者と下書き・アーカイブの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = MeetingPack::factory()->create([
            'name' => '削除対象_下書き',
            'status' => MeetingPackStatus::Draft,
        ]);
        $archivedPlan = MeetingPack::factory()->create([
            'name' => '削除対象_アーカイブ',
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act: 下書きパックとアーカイブパックを削除
        $draftResponse = $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $draftPlan));
        $archivedResponse = $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $archivedPlan));

        // Assert: どちらも一覧へリダイレクトし、DBから削除されていること
        $draftResponse->assertRedirect(route('admin.meeting-packs.index'));
        $draftResponse->assertSessionHas('success', '面談パックを削除しました。');
        $archivedResponse->assertRedirect(route('admin.meeting-packs.index'));
        $archivedResponse->assertSessionHas('success', '面談パックを削除しました。');

        $this->assertDatabaseMissing('meeting_packs', ['id' => $draftPlan->id]);
        $this->assertDatabaseMissing('meeting_packs', ['id' => $archivedPlan->id]);
    }

    public function test_公開中は削除できず409が返る(): void
    {
        // Arrange: 管理者と公開中ステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $publishedPlan = MeetingPack::factory()->create([
            'name' => '公開中削除不可パック',
            'status' => MeetingPackStatus::Published,
        ]);

        // Act: 公開中パックへ削除リクエストを送信
        $response = $this->actingAs($admin)->deleteJson(
            route('admin.meeting-packs.destroy', $publishedPlan)
        );

        // Assert: 409が返り、メッセージとDB未削除が確認できること
        $response->assertStatus(409);
        $response->assertJsonPath(
            'message',
            '公開中の面談パックは削除できません。先に下書きに戻すか、アーカイブしてください。'
        );
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $publishedPlan->id,
            'status' => MeetingPackStatus::Published->value,
        ]);
    }

    public function test_存在しない_i_d指定時に404が返る(): void
    {
        // Arrange: 管理者ユーザーと存在しないIDを用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $nonExistentId = '01j00000000000000000000000';

        // Act: 存在しないIDで詳細・編集・更新・削除へアクセス
        $showResponse = $this->actingAs($admin)->get(route('admin.meeting-packs.show', ['plan' => $nonExistentId]));
        $editResponse = $this->actingAs($admin)->get(route('admin.meeting-packs.edit', ['plan' => $nonExistentId]));
        $updateResponse = $this->actingAs($admin)->patch(route('admin.meeting-packs.update', ['plan' => $nonExistentId]), [
            'name' => '存在しない更新',
            'meeting_count' => 1,
            'price' => 1000,
        ]);
        $deleteResponse = $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', ['plan' => $nonExistentId]));

        // Assert: すべて404が返ること
        $showResponse->assertStatus(404);
        $editResponse->assertStatus(404);
        $updateResponse->assertStatus(404);
        $deleteResponse->assertStatus(404);
    }
}
