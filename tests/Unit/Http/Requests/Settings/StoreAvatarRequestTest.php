<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Settings;

use App\Http\Requests\Settings\StoreAvatarRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * アバター画像アップロード StoreAvatarRequest の rules() を検証する Unit テスト。
 *
 * avatar（必須・画像・PNG/JPG/JPEG/WebP・2048KB以内）の検証を行う。
 */
class StoreAvatarRequestTest extends TestCase
{
    public function test_pn_g_jp_g_jpe_g_web_pの画像ファイルで通過する(): void
    {
        // Arrange
        $request = new StoreAvatarRequest;
        $files = [
            UploadedFile::fake()->image('avatar.png', 100, 100),
            UploadedFile::fake()->image('avatar.jpg', 100, 100),
            UploadedFile::fake()->image('avatar.jpeg', 100, 100),
            UploadedFile::fake()->image('avatar.webp', 100, 100),
        ];

        foreach ($files as $file) {
            // Act
            $validator = Validator::make(
                ['avatar' => $file],
                $request->rules(),
                $request->messages(),
            );

            // Assert
            $this->assertFalse($validator->fails());
        }
    }

    public function test_2048_k_bちょうどで通過する(): void
    {
        // Arrange
        $request = new StoreAvatarRequest;
        $file = UploadedFile::fake()->image('avatar.png', 100, 100)->size(2048);

        // Act
        $validator = Validator::make(
            ['avatar' => $file],
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertFalse($validator->fails());
    }

    public function test_画像ファイル未選択で拒否される(): void
    {
        // Arrange
        $request = new StoreAvatarRequest;
        $data = [];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['画像ファイルを選択してください'],
            $validator->errors()->get('avatar'),
        );
    }

    public function test_非対応形式で拒否される(): void
    {
        // Arrange
        $request = new StoreAvatarRequest;
        $cases = [
            UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            UploadedFile::fake()->image('animation.gif', 100, 100),
        ];

        foreach ($cases as $file) {
            // Act
            $validator = Validator::make(
                ['avatar' => $file],
                $request->rules(),
                $request->messages(),
            );

            // Assert
            $this->assertTrue($validator->fails());
            $this->assertSame(
                ['PNG / JPEG / WebP のいずれかでアップロードしてください'],
                $validator->errors()->get('avatar'),
            );
        }
    }

    public function test_2049_k_b超のファイルで拒否される(): void
    {
        // Arrange
        $request = new StoreAvatarRequest;
        $file = UploadedFile::fake()->image('avatar.png', 100, 100)->size(2049);

        // Act
        $validator = Validator::make(
            ['avatar' => $file],
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['ファイルサイズは 2 MB 以下にしてください'],
            $validator->errors()->get('avatar'),
        );
    }
}
