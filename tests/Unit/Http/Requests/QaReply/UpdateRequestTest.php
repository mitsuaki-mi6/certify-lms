<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\QaReply;

use App\Http\Requests\QaReply\UpdateRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * 質問回答更新 UpdateRequest の rules() を検証する Unit テスト。
 *
 * body（必須・5000文字以内・全角/半角空白のみ不可）の検証を行う。
 */
class UpdateRequestTest extends TestCase
{
    public function test_有効なbodyで通過する(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
            'body' => '回答の本文です。',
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

    public function test_bodyが5001文字でエラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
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
            ['回答は5000文字以内で入力してください'],
            $validator->errors()->get('body'),
        );
    }

    public function test_bodyが未入力でエラーになる(): void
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
            ['回答は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_bodyが半角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
            'body' => '  ',  // 半角スペースのみ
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
            ['回答は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_bodyが全角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new UpdateRequest();
        $data = [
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
            ['回答を入力してください'],
            $validator->errors()->get('body'),
        );
    }
}
