<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 管理者お知らせ配信一覧（GET /admin/announcements）の並び順・ページネーション・表示・空状態を検証する Feature テスト。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_配信履歴がdispatched_at降順で一覧表示される(): void
    {
        // Arrange
        // 管理者と配信日時の異なる履歴を作成
        $admin = $this->createAdmin();
        $older = $this->createAnnouncement($admin, [
            'title' => '古いお知らせ',
            'dispatched_at' => Carbon::create(2027, 1, 1, 10, 0, 0),
        ]);
        $newer = $this->createAnnouncement($admin, [
            'title' => '新しいお知らせ',
            'dispatched_at' => Carbon::create(2027, 1, 1, 12, 0, 0),
        ]);

        // Act
        // 一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        // Assert
        // dispatched_at 降順で表示されることを検証
        $response->assertOk();
        $response->assertSeeInOrder([
            $newer->title,
            $older->title,
        ]);
    }

    public function test_dispatched_atが同一日時の場合created_at降順で並ぶ(): void
    {
        // Arrange
        // 同一 dispatched_at で created_at が異なる履歴を作成
        $admin = $this->createAdmin();
        $sameDispatchedAt = Carbon::create(2027, 1, 1, 12, 0, 0);

        $earlierCreated = $this->createAnnouncement(
            $admin,
            [
                'title' => '先に作成された履歴',
                'dispatched_at' => $sameDispatchedAt,
            ],
            Carbon::create(2027, 1, 1, 11, 0, 0)
        );
        $laterCreated = $this->createAnnouncement(
            $admin,
            [
                'title' => '後に作成された履歴',
                'dispatched_at' => $sameDispatchedAt,
            ],
            Carbon::create(2027, 1, 1, 12, 0, 0)
        );

        // Act
        // 一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        // Assert
        // created_at 降順で並ぶことを検証
        $response->assertOk();
        $response->assertSeeInOrder([
            $laterCreated->title,
            $earlierCreated->title,
        ]);
    }

    public function test_21件以上で1ページ20件で表示され2ページ目に遷移できる(): void
    {
        // Arrange
        // 21件の配信履歴を作成（最新が先頭になるよう dispatched_at をずらす）
        $admin = $this->createAdmin();
        $baseTime = Carbon::create(2027, 1, 1, 12, 0, 0);

        for ($i = 1; $i <= 21; $i++) {
            $this->createAnnouncement($admin, [
                'title' => sprintf('お知らせ-%02d', $i),
                'dispatched_at' => $baseTime->copy()->addMinutes($i),
            ]);
        }

        // Act & Assert
        // 1ページ目は最新20件が表示され、最古の1件目は含まれない
        $page1 = $this->actingAs($admin)->get(route('admin.announcements.index'));
        $page1->assertOk();
        $page1->assertSee('お知らせ-21');
        $page1->assertSee('お知らせ-02');
        $page1->assertDontSee('お知らせ-01');

        // 2ページ目へ遷移すると最古の1件目が表示される
        $page2 = $this->actingAs($admin)->get(route('admin.announcements.index', ['page' => 2]));
        $page2->assertOk();
        $page2->assertSee('お知らせ-01');
        $page2->assertDontSee('お知らせ-21');
    }

    public function test_タイトル対象バッジなどが正しく表示される(): void
    {
        // Arrange
        // 資格・受講生・管理者と、資格指定の配信履歴を作成
        $admin = User::factory()->create([
            'name' => '山田管理者',
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $certification = Certification::factory()->create([
            'name' => '基本情報テスト資格',
        ]);
        $announcement = $this->createAnnouncement($admin, [
            'title' => '資格別案内タイトル',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
            'dispatched_count' => 15,
            'dispatched_at' => Carbon::create(2027, 1, 1, 13, 30, 0),
        ]);

        // Act
        // 一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        // Assert
        // タイトル・対象バッジ・対象名・配信件数・配信日時・配信者が表示されることを検証
        $response->assertOk();
        $response->assertSee($announcement->title);
        $response->assertSee(AnnouncementTargetType::Certification->label());
        $response->assertSee('基本情報テスト資格');
        $response->assertSee('15');
        $response->assertSee('2027/01/01 13:30');
        $response->assertSee('山田管理者');
    }

    public function test_配信履歴が0件のときに空状態メッセージが表示される(): void
    {
        // Arrange
        // 管理者のみ作成（配信履歴は0件）
        $admin = $this->createAdmin();

        // Act
        // 一覧画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        // Assert
        // 空状態メッセージが表示されることを検証
        $response->assertOk();
        $response->assertSee('まだ配信履歴がありません');
    }

    // テスト用の管理者ユーザーを作成する
    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }

    // テスト用の配信履歴を作成する
    private function createAnnouncement(
        User $admin,
        array $attributes = [],
        ?Carbon $createdAt = null
    ): Announcement {
        $dispatchedAt = $attributes['dispatched_at'] ?? Carbon::create(2027, 1, 1, 12, 0, 0);

        $announcement = Announcement::query()->create(array_merge([
            'title' => 'テストお知らせ',
            'body' => 'テスト本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
            'dispatched_count' => 0,
            'dispatched_at' => $dispatchedAt,
            'created_by' => $admin->id,
        ], $attributes));

        if ($createdAt !== null) {
            DB::table('announcements')
                ->where('id', $announcement->id)
                ->update([
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            $announcement->refresh();
        }

        return $announcement;
    }
}
