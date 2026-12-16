<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Http\Requests\MeetingPack\IndexRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * IndexRequest のバリデーションルールおよびエラーメッセージを検証する Unit テスト。
 */
class IndexRequestTest extends TestCase
{
    public function test_キーワードが空または100文字以内で通過する(): void
    {
        // Arrange
        $request = new IndexRequest;

        $nullValidator = Validator::make(['keyword' => null], $request->rules(), $request->messages());
        $emptyValidator = Validator::make(['keyword' => ''], $request->rules(), $request->messages());
        $maxValidator = Validator::make(['keyword' => str_repeat('あ', 100)], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($nullValidator->passes());
        $this->assertTrue($emptyValidator->passes());
        $this->assertTrue($maxValidator->passes());
    }

    public function test_キーワードが101文字超でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest;
        $validator = Validator::make([
            'keyword' => str_repeat('あ', 101),
        ], $request->rules(), $request->messages());

        // Act
        $fails = $validator->fails();
        $messages = $validator->errors()->get('keyword');

        // Assert
        $this->assertTrue($fails);
        $this->assertSame(['キーワードは100文字以内で入力してください'], $messages);
    }

    public function test_ステータスが空または有効値で通過する(): void
    {
        // Arrange
        $request = new IndexRequest;

        $nullValidator = Validator::make(['status' => null], $request->rules(), $request->messages());
        $emptyValidator = Validator::make(['status' => ''], $request->rules(), $request->messages());
        $draftValidator = Validator::make(['status' => MeetingPackStatus::Draft->value], $request->rules(), $request->messages());
        $publishedValidator = Validator::make(['status' => MeetingPackStatus::Published->value], $request->rules(), $request->messages());
        $archivedValidator = Validator::make(['status' => MeetingPackStatus::Archived->value], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($nullValidator->passes());
        $this->assertTrue($emptyValidator->passes());
        $this->assertTrue($draftValidator->passes());
        $this->assertTrue($publishedValidator->passes());
        $this->assertTrue($archivedValidator->passes());
    }

    public function test_ステータスが不正値でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest;
        $validator = Validator::make([
            'status' => 'invalid',
        ], $request->rules(), $request->messages());

        // Act
        $fails = $validator->fails();
        $messages = $validator->errors()->get('status');

        // Assert
        $this->assertTrue($fails);
        $this->assertSame(['正しいステータスを選択してください'], $messages);
    }
}
