<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プロフィール更新（PATCH /settings/profile）の Feature テスト。
 *
 * 氏名・自己紹介の更新、コーチ限定の固定面談 URL 更新、email 保護、バリデーションを検証する。
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_氏名と自己紹介を更新してリダイレクト(): void
    {
        // Arrange: 更新前の受講生ユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'name' => '更新前 氏名',
            'bio' => '更新前 自己紹介',
        ]);

        // Act: 氏名と自己紹介を更新
        $response = $this->actingAs($user)
            ->patch(route('settings.profile.update'), [
                'name' => '更新後 氏名',
                'bio' => '更新後 自己紹介',
            ]);

        // Assert: プロフィールタブへリダイレクトされ、フラッシュメッセージと DB 更新を確認
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $response->assertSessionHas('success', 'プロフィールを更新しました。');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => '更新後 氏名',
            'bio' => '更新後 自己紹介',
        ]);
    }

    public function test_コーチが固定面談_ur_lを含めてプロフィールを更新できる(): void
    {
        // Arrange: 固定面談 URL を持つコーチを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'name' => 'コーチ前',
            'bio' => '自己紹介前',
            'meeting_url' => 'https://meet.example.com/old-room',
        ]);

        // Act: 固定面談 URL を含めて更新
        $response = $this->actingAs($coach)
            ->patch(route('settings.profile.update'), [
                'name' => 'コーチ後',
                'bio' => '自己紹介後',
                'meeting_url' => 'https://meet.example.com/new-room',
            ]);

        // Assert: リダイレクトされ、meeting_url も更新されること
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $response->assertSessionHas('success', 'プロフィールを更新しました。');
        $this->assertDatabaseHas('users', [
            'id' => $coach->id,
            'name' => 'コーチ後',
            'bio' => '自己紹介後',
            'meeting_url' => 'https://meet.example.com/new-room',
        ]);
    }

    public function test_受講生・管理者が固定面談_ur_lを送っても更新されない(): void
    {
        // Arrange: 受講生と管理者を作成（meeting_url は初期値のまま）
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'meeting_url' => 'https://meet.example.com/student-keep',
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
            'meeting_url' => 'https://meet.example.com/admin-keep',
        ]);

        // Act: それぞれのロールで meeting_url を送信
        $studentResponse = $this->actingAs($student)
            ->patch(route('settings.profile.update'), [
                'name' => '受講生 更新後',
                'bio' => '受講生 自己紹介',
                'meeting_url' => 'https://meet.example.com/hacked',
            ]);
        $adminResponse = $this->actingAs($admin)
            ->patch(route('settings.profile.update'), [
                'name' => '管理者 更新後',
                'bio' => '管理者 自己紹介',
                'meeting_url' => 'https://meet.example.com/hacked',
            ]);

        // Assert: どちらもリダイレクトされるが、meeting_url は変更されないこと
        $studentResponse->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $adminResponse->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'name' => '受講生 更新後',
            'meeting_url' => 'https://meet.example.com/student-keep',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'name' => '管理者 更新後',
            'meeting_url' => 'https://meet.example.com/admin-keep',
        ]);
    }

    public function test_メールアドレスをリクエストに含めても変更されない(): void
    {
        // Arrange: 元のメールアドレスを持つユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'name' => '変更前',
            'email' => 'original@example.com',
        ]);

        // Act: email を含めてプロフィール更新を送信
        $response = $this->actingAs($user)
            ->patch(route('settings.profile.update'), [
                'name' => '変更後',
                'email' => 'changed@example.com',
                'bio' => '自己紹介',
            ]);

        // Assert: name は更新され、email は元のまま維持されること
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => '変更後',
            'email' => 'original@example.com',
        ]);
    }

    public function test_バリデーションエラー時に_d_bが更新されない(): void
    {
        // Arrange: 更新前のユーザーを作成
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'name' => '元の氏名',
            'bio' => '元の自己紹介',
        ]);

        // Act: 必須の name を空にして更新を送信
        $response = $this->actingAs($user)
            ->patch(route('settings.profile.update'), [
                'name' => '',
                'bio' => '更新されない自己紹介',
            ]);

        // Assert: バリデーションエラーが返り、DB が変更されないこと
        $response->assertSessionHasErrors(['name']);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => '元の氏名',
            'bio' => '元の自己紹介',
        ]);
    }
}
