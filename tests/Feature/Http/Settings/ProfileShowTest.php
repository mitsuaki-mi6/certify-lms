<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 設定・プロフィール画面表示（GET /settings/profile）の Feature テスト。
 *
 * 本人情報の表示、タブ切替（?tab=）、不正タブ値の丸め、ロール別の固定面談 URL 表示制御を検証する。
 */
class ProfileShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_本人の氏名・メール・自己紹介・ロール・ステータスが表示される(): void
    {
        // Arrange: 表示確認用の受講生ユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'name' => '山田 太郎',
            'email' => 'taro.yamada@example.com',
            'bio' => '資格取得に向けて学習中です。',
        ]);

        // Act: プロフィール設定画面を表示
        $response = $this->actingAs($user)
            ->get(route('settings.profile.edit'));

        // Assert: 200 OK で本人の情報・ロール・ステータスが表示されること
        $response->assertOk();
        $response->assertSee('山田 太郎');
        $response->assertSee('taro.yamada@example.com');
        $response->assertSee('資格取得に向けて学習中です。');
        $response->assertSee($user->role->label());
        $response->assertSee($user->status->label());
    }

    public function test_passwordタブを指定するとパスワードタブが表示される(): void
    {
        // Arrange: ログイン用ユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act: ?tab=password でアクセス
        $response = $this->actingAs($user)
            ->get(route('settings.profile.edit', ['tab' => 'password']));

        // Assert: パスワード変更フォームの項目が表示されること
        $response->assertOk();
        $response->assertSee('name="current_password"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="password_confirmation"', false);
    }

    public function test_不正なタブ指定時はプロフィールタブに丸められる(): void
    {
        // Arrange: ログイン用ユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'bio' => 'プロフィールタブ確認用テキスト',
        ]);

        // Act: 不正な ?tab= 値を指定してアクセス
        $response = $this->actingAs($user)
            ->get(route('settings.profile.edit', ['tab' => 'invalid-tab']));

        // Assert: profile に丸められ、プロフィール側の内容が表示されること
        $response->assertOk();
        $response->assertSee('プロフィールタブ確認用テキスト');
        $response->assertDontSee('name="current_password"', false);
    }

    public function test_コーチのみ固定面談_ur_lの入力欄が表示される(): void
    {
        // Arrange: 固定面談 URL を持つコーチを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'meeting_url' => 'https://meet.example.com/coach-room',
        ]);

        // Act: プロフィール設定画面を表示
        $response = $this->actingAs($coach)
            ->get(route('settings.profile.edit'));

        // Assert: 固定面談 URL の入力欄と現在値が表示されること
        $response->assertOk();
        $response->assertSee('name="meeting_url"', false);
        $response->assertSee('https://meet.example.com/coach-room');
    }

    public function test_受講生・管理者には固定面談_ur_lの入力欄が表示されない(): void
    {
        // Arrange: 受講生と管理者を作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);

        // Act: それぞれのユーザーでプロフィール設定画面を表示
        $studentResponse = $this->actingAs($student)
            ->get(route('settings.profile.edit'));
        $adminResponse = $this->actingAs($admin)
            ->get(route('settings.profile.edit'));

        // Assert: どちらも固定面談 URL の入力欄が表示されないこと
        $studentResponse->assertOk();
        $studentResponse->assertDontSee('name="meeting_url"', false);

        $adminResponse->assertOk();
        $adminResponse->assertDontSee('name="meeting_url"', false);
    }
}
