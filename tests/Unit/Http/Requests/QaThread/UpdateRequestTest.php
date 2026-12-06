<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\QaThread;

use App\Http\Requests\QaThread\UpdateRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * 質問スレッド更新 UpdateRequest の rules() を検証する Unit テスト。
 *
 * title（必須・200文字以内・全角/半角空白のみ不可）・body（必須・5000文字以内・全角/半角空白のみ不可）の検証を検証する。
 */
class UpdateRequestTest extends TestCase
{
    public function test_有効なtitle・bodyで通過する(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
            'title' => '更新後のスレッドタイトル',
            'body' => '更新後の質問本文です。',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_titleが200文字ちょうどで通過する(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
            'title' => str_repeat('あ', 200),
            'body' => '更新後の質問本文です。',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_bodyが5000文字ちょうどで通過する(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
            'title' => '更新後のスレッドタイトル',
            'body' => str_repeat('あ', 5000),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_データ（タイトル、質問本文）未入力でエラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();
        // 入力データ無し
        $data = [];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
        $this->assertSame(
            ['質問は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_titleが201文字でエラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => str_repeat('あ', 201),
            'body' => '更新後の質問本文です。',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは200文字以内で入力してください'],
            $validator->errors()->get('title'),
        );
    }

    public function test_bodyが5001文字でエラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => '更新後のスレッドタイトル',
            'body' => str_repeat('あ', 5001),
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['質問は5000文字以内で入力してください'],
            $validator->errors()->get('body'),
        );
    }

    public function test_titleが半角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => ' ',  // 半角スペースのみ
            'body' => '更新後の質問本文です。',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
    }

    public function test_titleが全角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => '　　',  // 全角スペースのみ
            'body' => '更新後の質問本文です。',
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルを入力してください'],
            $validator->errors()->get('title'),
        );
    }

    public function test_bodyが半角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => '更新後のスレッドタイトル',
            'body' => ' ',  // 半角スペースのみ
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['質問は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_bodyが全角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();

        $data = [
            'title' => '更新後のスレッドタイトル',
            'body' => '　　',  // 全角スペースのみ
        ];

        // Act
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['質問を入力してください'],
            $validator->errors()->get('body'),
        );
    }
}
