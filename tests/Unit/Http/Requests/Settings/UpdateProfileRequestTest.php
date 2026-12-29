<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Settings;

use App\Http\Requests\Settings\UpdateProfileRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * プロフィール更新 UpdateProfileRequest の rules() を検証する Unit テスト。
 *
 * name（必須・50文字以内・全角/半角空白のみ不可）、bio（任意・1000文字以内）、
 * meeting_url（任意・URL形式・500文字以内）の検証を行う。
 */
class UpdateProfileRequestTest extends TestCase
{
    public function test_正常な入力値で通過する(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => str_repeat('あ', 50),
            'bio' => str_repeat('い', 1000),
            'meeting_url' => 'https://example.com/'.str_repeat('a', 480),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_bioとmeeting_urlがnullまたは省略でも通過する(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => '山田 太郎',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること

        $dataWithNull = [
            'name' => '山田 太郎',
            'bio' => null,
            'meeting_url' => null,
        ];

        $validatorWithNull = Validator::make(
            $dataWithNull,
            $request->rules(),
            $request->messages(),
        );

        $this->assertFalse($validatorWithNull->fails()); // null でも成功すること
    }

    public function test_name未入力で拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['氏名は必須です'],
            $validator->errors()->get('name'),
        );
    }

    public function test_nameが51文字以上で拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => str_repeat('あ', 51),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['氏名は50文字以内で入力してください'],
            $validator->errors()->get('name'),
        );
    }

    public function test_nameが空白または全角スペースのみで拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;

        // Act & Assert（半角スペースのみ：required が先に評価される）
        $halfSpaceValidator = Validator::make(
            ['name' => '  '],
            $request->rules(),
            $request->messages(),
        );
        $this->assertTrue($halfSpaceValidator->fails());
        $this->assertSame(
            ['氏名は必須です'],
            $halfSpaceValidator->errors()->get('name'),
        );

        // Act & Assert（全角スペースのみ：本環境の required 判定で先に弾かれる）
        $fullSpaceValidator = Validator::make(
            ['name' => '  '],
            $request->rules(),
            $request->messages(),
        );
        $this->assertTrue($fullSpaceValidator->fails());
        $this->assertSame(
            ['氏名は必須です'],
            $fullSpaceValidator->errors()->get('name'),
        );
    }

    public function test_bioが1001文字以上で拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => '山田 太郎',
            'bio' => str_repeat('あ', 1001),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['自己紹介は1000文字以内で入力してください'],
            $validator->errors()->get('bio'),
        );
    }

    public function test_meeting_urlが不正_ur_l形式で拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => '山田 太郎',
            'meeting_url' => 'not-a-url',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['固定面談 URL は有効な URL 形式で入力してください'],
            $validator->errors()->get('meeting_url'),
        );
    }

    public function test_meeting_urlが501文字以上で拒否される(): void
    {
        // Arrange
        $request = new UpdateProfileRequest;
        $data = [
            'name' => '山田 太郎',
            'meeting_url' => 'https://example.com/'.str_repeat('a', 481),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['固定面談 URL は500文字以内で入力してください'],
            $validator->errors()->get('meeting_url'),
        );
    }
}
