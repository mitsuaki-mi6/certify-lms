<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * パスワード変更（PUT /settings/password）の Feature テスト。
 */
class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_現在のパスワードと新しいパスワードが有効なら更新される(): void
    {
        // Arrange: 現在のパスワードを持つユーザーを作成
        $currentPassword = 'CurrentPassword123!';
        $newPassword = 'NewPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($currentPassword),
        ]);

        // Act: 有効な入力でパスワード変更を実行
        $response = $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => $currentPassword,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ]);

        // Assert: リダイレクト・フラッシュ・パスワード更新を確認
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']));
        $response->assertSessionHas('success', 'パスワードを更新しました。');
        $response->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($newPassword, $user->password));
    }

    public function test_現在のパスワード不一致の場合エラーで更新されない(): void
    {
        // Arrange: 現在のパスワードを持つユーザーを作成
        $originalPassword = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($originalPassword),
        ]);

        // Act: 誤った current_password で更新を実行
        $response = $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => 'WrongPassword123!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ]);

        // Assert: updatePassword エラーバッグ付きで戻り、パスワードが変更されないこと
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']));
        $response->assertSessionHasErrorsIn('updatePassword', ['current_password']);
        $this->assertTrue(Hash::check($originalPassword, $user->password));
    }

    public function test_新しいパスワードが8文字未満だとエラーで更新されない(): void
    {
        // Arrange: 現在のパスワードを持つユーザーを作成
        $originalPassword = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($originalPassword),
        ]);

        // Act: 8文字未満の password で更新を実行
        $response = $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => $originalPassword,
                'password' => 'short7!',
                'password_confirmation' => 'short7!',
            ]);

        // Assert: updatePassword エラーバッグ付きで戻り、パスワードが変更されないこと
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']));
        $response->assertSessionHasErrorsIn('updatePassword', ['password']);
        $this->assertTrue(Hash::check($originalPassword, $user->password));
    }

    public function test_新しいパスワードが一致しないとエラーで更新されない(): void
    {
        // Arrange: 現在のパスワードを持つユーザーを作成
        $originalPassword = 'CurrentPassword123!';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'password' => Hash::make($originalPassword),
        ]);

        // Act: password_confirmation が一致しない状態で更新を実行
        $response = $this->actingAs($user)
            ->put(route('settings.password.update'), [
                'current_password' => $originalPassword,
                'password' => 'NewPassword123!',
                'password_confirmation' => 'DifferentPassword123!',
            ]);

        // Assert: updatePassword エラーバッグ付きで戻り、パスワードが変更されないこと
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']));
        $response->assertSessionHasErrorsIn('updatePassword', ['password']);
        $this->assertTrue(Hash::check($originalPassword, $user->password));
    }
}
