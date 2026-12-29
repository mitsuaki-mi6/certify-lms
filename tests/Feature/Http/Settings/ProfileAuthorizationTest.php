<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 設定・プロフィール系 5 エンドポイントの認証・認可・アクセス制御テスト。
 *
 * 全ルートが auth ミドルウェアのみ（active-learning / role 制限なし）であることを検証する。
 */
class ProfileAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証でプロフィール画面を開くとログイン画面へリダイレクト(): void
    {
        // Act: 未認証状態でプロフィール画面へアクセス
        $response = $this->get(route('settings.profile.edit'));

        // Assert: /login へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
    }

    public function test_未認証でプロフィール更新を送るとログイン画面へリダイレクト(): void
    {
        // Arrange: 既存ユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'name' => '変更前氏名',
            'bio' => '変更前自己紹介',
        ]);

        // Act: 未認証状態でプロフィール更新を送信
        $response = $this->patch(route('settings.profile.update'), [
            'name' => '不正更新氏名',
            'bio' => '不正更新自己紹介',
        ]);

        // Assert: /login へリダイレクトされ、DB が更新されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => '変更前氏名',
            'bio' => '変更前自己紹介',
        ]);
    }

    public function test_未認証でアバター登録を送るとログイン画面へリダイレクト(): void
    {
        // Arrange: テスト用の仮フォルダを用意し既存ユーザーを作成
        Storage::fake('public');
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => null,
        ]);

        // Act: 未認証状態でアバター画像をアップロード
        $response = $this->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
        ]);

        // Assert: /login へリダイレクトされ、DB・ストレージが更新されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $user->refresh();
        $this->assertNull($user->avatar_url);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_未認証でアバター削除を送るとログイン画面へリダイレクト(): void
    {
        // Arrange: テスト用の仮フォルダを用意し既存アバターを持つユーザーを作成
        Storage::fake('public');
        $path = 'avatars/existing.png';
        Storage::disk('public')->put($path, 'dummy-image-content');

        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => $path,
        ]);

        // Act: 未認証状態でアバター削除を送信
        $response = $this->delete(route('settings.avatar.destroy'));

        // Assert: /login へリダイレクトされ、DB・ストレージが削除されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'avatar_url' => $path,
        ]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_未認証でパスワード変更を送るとログイン画面へリダイレクト(): void
    {
        // Arrange: 既存パスワードを持つユーザーを作成
        $originalPassword = 'OldPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($originalPassword),
        ]);

        // Act: 未認証状態でパスワード変更を送信
        $response = $this->put(route('settings.password.update'), [
            'current_password' => $originalPassword,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        // Assert: /login へリダイレクトされ、パスワードが更新されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $user->refresh();
        $this->assertTrue(Hash::check($originalPassword, $user->password));
    }

    public function test_受講生が全5エンドポイントを利用できる(): void
    {
        // Arrange: テスト用の仮フォルダを用意し受講中ステータス・受講生ロールのユーザーを作成
        Storage::fake('public');
        $password = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($password),
        ]);

        // Act & Assert: 全 5 エンドポイントがエラーなく通ることを確認
        $this->runAllFiveEndpoints($user, $password);
    }

    public function test_コーチが全5エンドポイントを利用できる(): void
    {
        // Arrange: テスト用の仮フォルダを用意し受講中ステータス・コーチロールのユーザーを作成
        Storage::fake('public');
        $password = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($password),
        ]);

        // Act & Assert: 固定面談 URL を含めて全 5 エンドポイントがエラーなく通ることを確認
        $this->runAllFiveEndpoints($user, $password, 'https://meet.example.com/room');
    }

    public function test_管理者が全5エンドポイントを利用できる(): void
    {
        // Arrange: テスト用の仮フォルダを用意し受講中ステータス・管理者ロールのユーザーを作成
        Storage::fake('public');
        $password = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($password),
        ]);

        // Act & Assert: 全 5 エンドポイントがエラーなく通ることを確認
        $this->runAllFiveEndpoints($user, $password);
    }

    public function test_修了済みの受講生でも全5エンドポイントを利用できる(): void
    {
        // Arrange: テスト用の仮フォルダを用意し修了済ステータス・受講生ロールのユーザーを作成
        Storage::fake('public');
        $password = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Graduated,
            'password' => Hash::make($password),
        ]);

        // Act & Assert: 修了済でも全 5 エンドポイントがエラーなく通ることを確認
        $this->runAllFiveEndpoints($user, $password);
    }

    /**
     * 指定ユーザーで全 5 エンドポイントに順次アクセスし、正常に処理されることを検証する。
     */
    private function runAllFiveEndpoints(User $user, string $currentPassword, ?string $meetingUrl = null): void
    {
        // プロフィール更新用データ（コーチの場合は固定面談 URL を追加）
        $profilePayload = [
            'name' => '更新後 氏名',
            'bio' => '更新後 自己紹介',
        ];
        if ($meetingUrl !== null) {
            $profilePayload['meeting_url'] = $meetingUrl;
        }

        // 1. プロフィール画面表示（200 OK が返ること）
        $this->actingAs($user)
            ->get(route('settings.profile.edit'))
            ->assertOk();

        // 2. プロフィール更新（プロフィールタブへ戻りエラーがないこと）
        $this->actingAs($user)
            ->patch(route('settings.profile.update'), $profilePayload)
            ->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']))
            ->assertSessionHasNoErrors();

        // 3. アバター画像アップロード（プロフィールタブへ戻りエラーがないこと）
        $this->actingAs($user)
            ->post(route('settings.avatar.store'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
            ])
            ->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']))
            ->assertSessionHasNoErrors();

        // 4. アバター画像削除（プロフィールタブへ戻りエラーがないこと）
        $this->actingAs($user)
            ->delete(route('settings.avatar.destroy'))
            ->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']))
            ->assertSessionHasNoErrors();

        // 5. パスワード変更（パスワードタブへ戻り updatePassword バッグにエラーがないこと）
        $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => $currentPassword,
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect(route('settings.profile.edit', ['tab' => 'password']))
            ->assertSessionHasNoErrors('updatePassword');
    }
}
