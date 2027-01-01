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
use Tests\TestCase;

/**
 * 管理者お知らせ配信詳細（GET /admin/announcements/{announcement}）の表示・セキュリティ・不可逆 UI・404 を検証する Feature テスト。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_全受講生指定の詳細情報が正しく表示される(): void
    {
        // Arrange
        // 管理者と全受講生指定の配信履歴を作成
        $admin = $this->createAdmin('鈴木管理者');
        $announcement = $this->createAnnouncement($admin, [
            'title' => '全体連絡タイトル',
            'body' => '全受講生向けの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'dispatched_count' => 42,
            'dispatched_at' => Carbon::create(2027, 1, 1, 10, 15, 0),
        ]);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // タイトル・対象バッジ・配信件数・配信日時・配信者・本文が表示されることを検証
        $response->assertOk();
        $response->assertSee('全体連絡タイトル');
        $response->assertSee(AnnouncementTargetType::AllStudents->label());
        $response->assertSee('42 件');
        $response->assertSee('2027/01/01 10:15');
        $response->assertSee('鈴木管理者');
        $response->assertSee('全受講生向けの本文です。');
    }

    public function test_資格指定の詳細情報が正しく表示される(): void
    {
        // Arrange
        // 管理者・資格・資格指定の配信履歴を作成
        $admin = $this->createAdmin('佐藤管理者');
        $certification = Certification::factory()->create([
            'name' => '応用情報テスト資格',
        ]);
        $announcement = $this->createAnnouncement($admin, [
            'title' => '資格別連絡タイトル',
            'body' => '資格対象者向けの本文です。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
            'dispatched_count' => 12,
            'dispatched_at' => Carbon::create(2027, 1, 1, 11, 0, 0),
        ]);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // 対象バッジと資格名を含む詳細情報が表示されることを検証
        $response->assertOk();
        $response->assertSee('資格別連絡タイトル');
        $response->assertSee(AnnouncementTargetType::Certification->label());
        $response->assertSee('応用情報テスト資格');
        $response->assertSee('12 件');
        $response->assertSee('2027/01/01 11:00');
        $response->assertSee('佐藤管理者');
        $response->assertSee('資格対象者向けの本文です。');
    }

    public function test_ユーザー指定の詳細情報が正しく表示される(): void
    {
        // Arrange
        // 管理者・対象受講生・ユーザー指定の配信履歴を作成
        $admin = $this->createAdmin('高橋管理者');
        $targetStudent = User::factory()->create([
            'name' => '田中受講生',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $announcement = $this->createAnnouncement($admin, [
            'title' => '個別連絡タイトル',
            'body' => '個別受講生向けの本文です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $targetStudent->id,
            'dispatched_count' => 1,
            'dispatched_at' => Carbon::create(2027, 1, 1, 12, 30, 0),
        ]);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // 対象バッジと受講生名を含む詳細情報が表示されることを検証
        $response->assertOk();
        $response->assertSee('個別連絡タイトル');
        $response->assertSee(AnnouncementTargetType::User->label());
        $response->assertSee('田中受講生');
        $response->assertSee('1 件');
        $response->assertSee('2027/01/01 12:30');
        $response->assertSee('高橋管理者');
        $response->assertSee('個別受講生向けの本文です。');
    }

    public function test_本文の改行が保持されて表示される(): void
    {
        // Arrange
        // 改行を含む配信履歴を作成
        $admin = $this->createAdmin();
        $body = "1行目のお知らせ\n2行目の詳細\n3行目の補足";
        $announcement = $this->createAnnouncement($admin, [
            'body' => $body,
        ]);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // whitespace-pre-wrap クラスと改行を含む本文が出力されることを検証
        $response->assertOk();
        $response->assertSee('whitespace-pre-wrap', false);
        $response->assertSee($body);
    }

    public function test_本文の_htm_l_scriptタグがエスケープされて出力される(): void
    {
        // Arrange
        // script タグと HTML タグを含む配信履歴を作成
        $admin = $this->createAdmin();
        $payload = '<script>alert("xss")</script><img src=x onerror=alert(1)>';
        $announcement = $this->createAnnouncement($admin, [
            'body' => $payload,
        ]);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // エスケープ済み文字列が出力され、生タグが出力されないことを検証
        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_編集_削除_再配信ボタンが表示されない(): void
    {
        // Arrange
        // 管理者と配信履歴を作成
        $admin = $this->createAdmin();
        $announcement = $this->createAnnouncement($admin);

        // Act
        // 詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        // Assert
        // 不可逆 UI として編集・削除・再配信ボタン／文言が存在しないことを検証
        $response->assertOk();
        $response->assertDontSee('編集');
        $response->assertDontSee('削除');
        $response->assertDontSee('再配信');
        $response->assertDontSee('取消');
    }

    public function test_存在しないannouncement_i_dにアクセスすると404(): void
    {
        // Arrange
        // 管理者を作成
        $admin = $this->createAdmin();

        // Act
        // 存在しない ID で詳細画面へアクセス
        $response = $this->actingAs($admin)->get(route('admin.announcements.show', 999999));

        // Assert
        // 404 が返ることを検証
        $response->assertNotFound();
    }

    // テスト用の管理者ユーザーを作成する
    private function createAdmin(string $name = 'テスト管理者'): User
    {
        return User::factory()->create([
            'name' => $name,
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }

    // テスト用の配信履歴を作成する
    private function createAnnouncement(User $admin, array $attributes = []): Announcement
    {
        return Announcement::query()->create(array_merge([
            'title' => 'テストお知らせ',
            'body' => 'テスト本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
            'dispatched_count' => 0,
            'dispatched_at' => Carbon::create(2027, 1, 1, 12, 0, 0),
            'created_by' => $admin->id,
        ], $attributes));
    }
}
