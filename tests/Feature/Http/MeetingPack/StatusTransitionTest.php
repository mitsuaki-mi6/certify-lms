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
 * 管理者向け面談パック状態遷移（publish / archive / unarchive）の検証。
 * 認証・認可、正常遷移、不正遷移（409）、存在しないID（404）を確認する。
 */
class StatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが状態遷移でログイン画面へリダイレクトされ_d_bが更新されない(): void
    {
        // Arrange: 初期状態の面談パックを作成
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 未認証状態で publish / archive / unarchive エンドポイントへ送信
        $publishResponse = $this->post(route('admin.meeting-packs.publish', $plan));
        $archiveResponse = $this->post(route('admin.meeting-packs.archive', $plan));
        $unarchiveResponse = $this->post(route('admin.meeting-packs.unarchive', $plan));

        // Assert: すべてログイン画面へリダイレクトされ、DBが更新されていないこと
        $publishResponse->assertStatus(302);
        $publishResponse->assertRedirect('/login');
        $archiveResponse->assertStatus(302);
        $archiveResponse->assertRedirect('/login');
        $unarchiveResponse->assertStatus(302);
        $unarchiveResponse->assertRedirect('/login');

        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_受講生・コーチが状態遷移で403になり_d_bが更新されない(): void
    {
        // Arrange: 受講生・コーチと初期状態の面談パックを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act & Assert: 受講生・コーチともに各エンドポイントで403になること
        foreach ([$student, $coach] as $user) {
            $this->actingAs($user)
                ->post(route('admin.meeting-packs.publish', $plan))
                ->assertStatus(403);
            $this->actingAs($user)
                ->post(route('admin.meeting-packs.archive', $plan))
                ->assertStatus(403);
            $this->actingAs($user)
                ->post(route('admin.meeting-packs.unarchive', $plan))
                ->assertStatus(403);
        }

        // Assert: DBが更新されていないこと
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'status' => MeetingPackStatus::Draft->value,
        ]);
    }

    public function test_下書きから公開中に遷移できる(): void
    {
        // Arrange: 管理者と下書きステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);

        // Act: 公開エンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.publish', $plan));

        // Assert: 詳細画面へリダイレクトし、公開中ステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $response->assertSessionHas('success', '面談パックを公開しました。');

        $plan->refresh();
        $this->assertSame(MeetingPackStatus::Published, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_公開中からアーカイブに遷移できる(): void
    {
        // Arrange: 管理者と公開中ステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Published,
        ]);

        // Act: アーカイブエンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.archive', $plan));

        // Assert: 詳細画面へリダイレクトし、アーカイブステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $response->assertSessionHas('success', '面談パックをアーカイブしました。');

        $plan->refresh();
        $this->assertSame(MeetingPackStatus::Archived, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_アーカイブから下書きに戻せる(): void
    {
        // Arrange: 管理者とアーカイブステータスの面談パックを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act: 下書き戻しエンドポイントを呼び出し
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.unarchive', $plan));

        // Assert: 詳細画面へリダイレクトし、下書きステータスと更新者IDが記録されること
        $response->assertRedirect(route('admin.meeting-packs.show', $plan));
        $response->assertSessionHas('success', '面談パックを下書きに戻しました。');

        $plan->refresh();
        $this->assertSame(MeetingPackStatus::Draft, $plan->status);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_不正な公開遷移で409が返る(): void
    {
        // Arrange: 管理者と、下書き以外の面談パック（公開中・アーカイブ）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $publishedPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Published,
        ]);
        $archivedPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act & Assert: いずれも409が返り、ステータスが変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.publish', $publishedPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.publish', $archivedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('meeting_packs', [
            'id' => $publishedPlan->id,
            'status' => MeetingPackStatus::Published->value,
        ]);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $archivedPlan->id,
            'status' => MeetingPackStatus::Archived->value,
        ]);
    }

    public function test_不正なアーカイブ遷移で409が返る(): void
    {
        // Arrange: 管理者と、公開中以外の面談パック（下書き・アーカイブ）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);
        $archivedPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Archived,
        ]);

        // Act & Assert: いずれも409が返り、ステータスが変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.archive', $draftPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.archive', $archivedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('meeting_packs', [
            'id' => $draftPlan->id,
            'status' => MeetingPackStatus::Draft->value,
        ]);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $archivedPlan->id,
            'status' => MeetingPackStatus::Archived->value,
        ]);
    }

    public function test_不正な下書き戻し遷移で409が返る(): void
    {
        // Arrange: 管理者と、アーカイブ以外の面談パック（下書き・公開中）を作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $draftPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Draft,
        ]);
        $publishedPlan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Published,
        ]);

        // Act & Assert: いずれも409が返り、ステータスが変更されないこと
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.unarchive', $draftPlan))
            ->assertStatus(409);
        $this->actingAs($admin)
            ->postJson(route('admin.meeting-packs.unarchive', $publishedPlan))
            ->assertStatus(409);

        $this->assertDatabaseHas('meeting_packs', [
            'id' => $draftPlan->id,
            'status' => MeetingPackStatus::Draft->value,
        ]);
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

        // Act & Assert: 各状態遷移エンドポイントで404が返ること
        $this->actingAs($admin)
            ->post(route('admin.meeting-packs.publish', ['plan' => $nonExistentId]))
            ->assertStatus(404);
        $this->actingAs($admin)
            ->post(route('admin.meeting-packs.archive', ['plan' => $nonExistentId]))
            ->assertStatus(404);
        $this->actingAs($admin)
            ->post(route('admin.meeting-packs.unarchive', ['plan' => $nonExistentId]))
            ->assertStatus(404);
    }
}
