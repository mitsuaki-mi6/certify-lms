<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\MeetingPack;

use App\Http\Requests\MeetingPack\StoreRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * StoreRequest のバリデーションルールおよびエラーメッセージを検証する Unit テスト。
 */
class StoreRequestTest extends TestCase
{
    public function test_必須項目と任意項目の正常値で通過する(): void
    {
        // Arrange
        $request = new StoreRequest;
        $validator = Validator::make([
            'name' => '面談パック3回',
            'description' => '面談を3回受けられるパックです',
            'meeting_count' => 3,
            'price' => 10000,
            'stripe_price_id' => 'price_test_001',
            'sort_order' => 1,
        ], $request->rules(), $request->messages());

        // Act
        $passes = $validator->passes();

        // Assert
        $this->assertTrue($passes);
    }

    public function test_任意項目を省略して通過する(): void
    {
        // Arrange
        $request = new StoreRequest;
        $validator = Validator::make([
            'name' => '面談パック1回',
            'meeting_count' => 1,
            'price' => 0,
        ], $request->rules(), $request->messages());

        // Act
        $passes = $validator->passes();

        // Assert
        $this->assertTrue($passes);
    }

    public function test_パック名が未入力・101文字超でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;

        $requiredValidator = Validator::make([
            'name' => '',
            'meeting_count' => 1,
            'price' => 1000,
        ], $request->rules(), $request->messages());

        $overMaxValidator = Validator::make([
            'name' => str_repeat('あ', 101),
            'meeting_count' => 1,
            'price' => 1000,
        ], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['SKU名は必須です'], $requiredValidator->errors()->get('name'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['SKU名は100文字以内で入力してください'], $overMaxValidator->errors()->get('name'));
    }

    public function test_説明が2001文字超でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;
        $validator = Validator::make([
            'name' => '面談パック',
            'description' => str_repeat('あ', 2001),
            'meeting_count' => 1,
            'price' => 1000,
        ], $request->rules(), $request->messages());

        // Act
        $fails = $validator->fails();

        // Assert
        $this->assertTrue($fails);
        $this->assertSame(['説明は2000文字以内で入力してください'], $validator->errors()->get('description'));
    }

    public function test_面談回数が未入力・整数以外・範囲外でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;

        $requiredValidator = Validator::make([
            'name' => '面談パック',
            'price' => 1000,
        ], $request->rules(), $request->messages());

        $nonIntegerValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 'abc',
            'price' => 1000,
        ], $request->rules(), $request->messages());

        $zeroValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 0,
            'price' => 1000,
        ], $request->rules(), $request->messages());

        $overMaxValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 101,
            'price' => 1000,
        ], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['面談回数は必須です'], $requiredValidator->errors()->get('meeting_count'));

        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['面談回数は整数で入力してください'], $nonIntegerValidator->errors()->get('meeting_count'));

        $this->assertTrue($zeroValidator->fails());
        $this->assertSame(['面談回数は1〜100の整数で入力してください'], $zeroValidator->errors()->get('meeting_count'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['面談回数は1〜100の整数で入力してください'], $overMaxValidator->errors()->get('meeting_count'));
    }

    public function test_価格が未入力・整数以外・範囲外でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;

        $requiredValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
        ], $request->rules(), $request->messages());

        $nonIntegerValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => 'abc',
        ], $request->rules(), $request->messages());

        $negativeValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => -1,
        ], $request->rules(), $request->messages());

        $overMaxValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => 1000001,
        ], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['価格は必須です'], $requiredValidator->errors()->get('price'));

        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['価格は整数で入力してください'], $nonIntegerValidator->errors()->get('price'));

        $this->assertTrue($negativeValidator->fails());
        $this->assertSame(['価格は0〜1,000,000の整数で入力してください'], $negativeValidator->errors()->get('price'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['価格は0〜1,000,000の整数で入力してください'], $overMaxValidator->errors()->get('price'));
    }

    public function test_外部決済価格_i_dが256文字超でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;
        $validator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => 1000,
            'stripe_price_id' => str_repeat('a', 256),
        ], $request->rules(), $request->messages());

        // Act
        $fails = $validator->fails();

        // Assert
        $this->assertTrue($fails);
        $this->assertSame(['Stripe Price IDは255文字以内で入力してください'], $validator->errors()->get('stripe_price_id'));
    }

    public function test_並び順が整数以外・負数でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest;

        $nonIntegerValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => 1000,
            'sort_order' => 'abc',
        ], $request->rules(), $request->messages());

        $negativeValidator = Validator::make([
            'name' => '面談パック',
            'meeting_count' => 1,
            'price' => 1000,
            'sort_order' => -1,
        ], $request->rules(), $request->messages());

        // Act & Assert
        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['並び順は整数で入力してください'], $nonIntegerValidator->errors()->get('sort_order'));

        $this->assertTrue($negativeValidator->fails());
        $this->assertSame(['並び順は0以上の整数で入力してください'], $negativeValidator->errors()->get('sort_order'));
    }
}
