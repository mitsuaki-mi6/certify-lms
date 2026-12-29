<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\Settings\AvatarStorageFailedException;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * アバター画像アップロード・削除（POST / DELETE /settings/avatar）の Feature テスト。
 */
class AvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_アバター画像が保存されavatar_urlが更新される(): void
    {
        // Arrange: テスト用の仮フォルダを用意しユーザーを作成
        Storage::fake('public');
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => null,
        ]);

        // Act: アバター画像をアップロード
        $response = $this->actingAs($user)
            ->post(route('settings.avatar.store'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 200, 200),
            ]);

        // Assert: リダイレクトされ、avatar_url が /storage/avatars/... 形式で保存されること
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $response->assertSessionHas('success', 'アバター画像を更新しました。');
        $this->assertNotNull($user->avatar_url);
        $this->assertStringStartsWith('/storage/avatars/', $user->avatar_url);

        $diskPath = str_replace('/storage/', '', $user->avatar_url);
        Storage::disk('public')->assertExists($diskPath);
    }

    public function test_差し替え時に旧ファイルが削除される(): void
    {
        // Arrange: テスト用の仮フォルダを用意し、既存アバターとユーザーを作成
        Storage::fake('public');
        $oldDiskPath = 'avatars/old-avatar.png';
        Storage::disk('public')->put($oldDiskPath, 'old-image-content');

        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => '/storage/'.$oldDiskPath,
        ]);

        // Act: 新しいアバター画像をアップロードして差し替え
        $response = $this->actingAs($user)
            ->post(route('settings.avatar.store'), [
                'avatar' => UploadedFile::fake()->image('new-avatar.png', 200, 200),
            ]);

        // Assert: 旧ファイルが削除され、新ファイルが存在すること
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        Storage::disk('public')->assertMissing($oldDiskPath);

        $newDiskPath = str_replace('/storage/', '', (string) $user->avatar_url);
        Storage::disk('public')->assertExists($newDiskPath);
    }

    public function test_delet_eでavatar_urlが_nul_lになりファイルが消える(): void
    {
        // Arrange: テスト用の仮フォルダを用意し、既存アバターを持つユーザーを作成
        Storage::fake('public');
        $diskPath = 'avatars/current-avatar.png';
        Storage::disk('public')->put($diskPath, 'current-image-content');

        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => '/storage/'.$diskPath,
        ]);

        // Act: アバター削除を実行
        $response = $this->actingAs($user)
            ->delete(route('settings.avatar.destroy'));

        // Assert: avatar_url が NULL になり、ストレージからファイルが削除されること
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $response->assertSessionHas('success', 'アバター画像を削除しました。');
        $this->assertNull($user->avatar_url);
        Storage::disk('public')->assertMissing($diskPath);
    }

    public function test_ストレージ上にファイルが存在しなくても正常終了する(): void
    {
        // Arrange: テスト用の仮フォルダを用意し、DB にパスはあるが実体がない状態を作る
        Storage::fake('public');
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => '/storage/avatars/missing-avatar.png',
        ]);

        // Act: アバター削除を実行
        $response = $this->actingAs($user)
            ->delete(route('settings.avatar.destroy'));

        // Assert: エラーにならず正常終了し、avatar_url が NULL になること
        $user->refresh();
        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'profile']));
        $response->assertSessionHas('success', 'アバター画像を削除しました。');
        $this->assertNull($user->avatar_url);
    }

    public function test_保存失敗時に500エラーとなり既存画像が維持される(): void
    {
        // Arrange: 既存アバターを持つユーザーと、保存時に例外を投げるディスクモックを用意
        $existingAvatarUrl = '/storage/avatars/keep-avatar.png';
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'avatar_url' => $existingAvatarUrl,
        ]);

        $diskMock = Mockery::mock(Filesystem::class);
        $diskMock->shouldReceive('putFile')
            ->andThrow(new AvatarStorageFailedException);

        Storage::shouldReceive('disk')
            ->with('public')
            ->andReturn($diskMock);

        // Act: アバター画像をアップロード
        $response = $this->actingAs($user)
            ->post(route('settings.avatar.store'), [
                'avatar' => UploadedFile::fake()->image('avatar.png', 200, 200),
            ]);

        // Assert: 500 が返り、既存アバターが維持されること
        $user->refresh();
        $response->assertStatus(500);
        $this->assertSame($existingAvatarUrl, $user->avatar_url);
    }
}
