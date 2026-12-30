<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\EnrollmentNote;

use App\Http\Requests\EnrollmentNote\UpdateRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * 受講生メモ更新 UpdateRequest の rules() と messages() を検証する Unit テスト。
 *
 * body（必須・文字列・2000文字以内・空白のみ不可）の検証を行う。
 */
class UpdateRequestTest extends TestCase
{
    public function test_有効な文字列で通過する(): void
    {
        // Arrange
        // リクエストとルール・メッセージ定義を用意
        $request = new UpdateRequest;
        $rules = $request->rules();
        $messages = $request->messages();

        // Act
        // 認可判定と有効パターン（通常・2000文字・改行含む）でバリデーションを実行
        $authorized = $request->authorize();
        $shortValidator = Validator::make(['body' => 'メモ本文'], $rules, $messages);
        $maxValidator = Validator::make(['body' => str_repeat('あ', 2000)], $rules, $messages);
        $multilineValidator = Validator::make(['body' => "1行目\n2行目"], $rules, $messages);

        // Assert
        // 認可とすべてのバリデーションが通過することを検証
        $this->assertTrue($authorized);
        $this->assertFalse($shortValidator->fails());
        $this->assertFalse($maxValidator->fails());
        $this->assertFalse($multilineValidator->fails());
    }

    public function test_本文が未入力または空文字の場合にエラーになる(): void
    {
        // Arrange
        // リクエストとルール・メッセージ定義を用意
        $request = new UpdateRequest;
        $rules = $request->rules();
        $messages = $request->messages();

        // Act
        // 未入力・null・空文字でバリデーションを実行
        $missingValidator = Validator::make([], $rules, $messages);
        $nullValidator = Validator::make(['body' => null], $rules, $messages);
        $emptyValidator = Validator::make(['body' => ''], $rules, $messages);

        // Assert
        // いずれも必須エラーメッセージになることを検証
        $this->assertTrue($request->authorize());
        $this->assertTrue($missingValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $missingValidator->errors()->get('body'));
        $this->assertTrue($nullValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $nullValidator->errors()->get('body'));
        $this->assertTrue($emptyValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $emptyValidator->errors()->get('body'));
    }

    public function test_本文が半角スペースと全角スペースと改行のみの場合にエラーになる(): void
    {
        // Arrange
        // リクエストとルール・メッセージ定義を用意
        $request = new UpdateRequest;
        $rules = $request->rules();
        $messages = $request->messages();

        // Act
        // 半角・全角スペース・改行・複合空白の各パターンでバリデーションを実行
        $halfSpaceValidator = Validator::make(['body' => '  '], $rules, $messages);
        $fullSpaceValidator = Validator::make(['body' => '  '], $rules, $messages);
        $newlineValidator = Validator::make(['body' => "\n\r\n"], $rules, $messages);
        $mixedValidator = Validator::make(['body' => " \t  "], $rules, $messages);

        // Assert
        // trim 後に空扱いとなるため required エラーになることを検証
        $this->assertTrue($request->authorize());
        $this->assertTrue($halfSpaceValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $halfSpaceValidator->errors()->get('body'));
        $this->assertTrue($fullSpaceValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $fullSpaceValidator->errors()->get('body'));
        $this->assertTrue($newlineValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $newlineValidator->errors()->get('body'));
        $this->assertTrue($mixedValidator->fails());
        $this->assertSame(['メモ本文は必須です'], $mixedValidator->errors()->get('body'));
    }

    public function test_本文が2001文字以上の場合にエラーになる(): void
    {
        // Arrange
        // 2001文字のメモ本文を用意
        $request = new UpdateRequest;
        $data = [
            'body' => str_repeat('あ', 2001),
        ];

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        // 文字数上限エラーメッセージになることを検証
        $this->assertTrue($request->authorize());
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['メモ本文は2000文字以内で入力してください'],
            $validator->errors()->get('body'),
        );
    }

    public function test_本文が文字列以外の場合にエラーになる(): void
    {
        // Arrange
        // リクエストとルール・メッセージ定義を用意
        $request = new UpdateRequest;
        $rules = $request->rules();
        $messages = $request->messages();

        // Act
        // 配列・数値でバリデーションを実行
        $arrayValidator = Validator::make(['body' => ['メモ']], $rules, $messages);
        $intValidator = Validator::make(['body' => 12345], $rules, $messages);

        // Assert
        // 文字列以外が拒否されることを検証
        $this->assertTrue($request->authorize());
        $this->assertTrue($arrayValidator->fails());
        $this->assertNotEmpty($arrayValidator->errors()->get('body'));
        $this->assertTrue($intValidator->fails());
        $this->assertNotEmpty($intValidator->errors()->get('body'));
    }
}
