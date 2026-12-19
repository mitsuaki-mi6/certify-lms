<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Plan;

use App\Http\Requests\Plan\UpdateRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Plan\UpdateRequest の単体テスト。
 * 入力項目のバリデーションルールおよび日本語エラーメッセージを検証する。
 */
class UpdateRequestTest extends TestCase
{
    // 必須項目と任意項目の正常値で通過する
    public function test_必須項目と任意項目の正常値で通過する(): void
    {
        // テスト対象のリクエストからルールとメッセージを取得
        $request = new UpdateRequest;
        $validator = Validator::make([
            'name' => 'スタンダードプラン',
            'description' => '標準の受講プランです',
            'duration_days' => 180,
            'default_meeting_quota' => 10,
            'sort_order' => 1,
        ], $request->rules(), $request->messages());

        $this->assertTrue($validator->passes());
    }

    // 任意項目を省略して通過する
    public function test_任意項目を省略して通過する(): void
    {
        $request = new UpdateRequest;
        $validator = Validator::make([
            'name' => 'ライトプラン',
            'duration_days' => 1,
            'default_meeting_quota' => 0,
        ], $request->rules(), $request->messages());

        $this->assertTrue($validator->passes());
    }

    // プラン名が未入力・101文字超でエラーになる
    public function test_プラン名が未入力・101文字超でエラーになる(): void
    {
        $request = new UpdateRequest;

        // プラン名未入力
        $requiredValidator = Validator::make([
            'name' => '',
            'duration_days' => 180,
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        // プラン名101文字超
        $overMaxValidator = Validator::make([
            'name' => str_repeat('あ', 101),
            'duration_days' => 180,
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['プラン名は必須です'], $requiredValidator->errors()->get('name'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['プラン名は100文字以内で入力してください'], $overMaxValidator->errors()->get('name'));
    }

    // 説明が2001文字超でエラーになる
    public function test_説明が2001文字超でエラーになる(): void
    {
        $request = new UpdateRequest;
        $validator = Validator::make([
            'name' => 'スタンダードプラン',
            'description' => str_repeat('あ', 2001),
            'duration_days' => 180,
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        $this->assertTrue($validator->fails());
        $this->assertSame(['説明は2000文字以内で入力してください'], $validator->errors()->get('description'));
    }

    // 受講期間が未入力・整数以外・範囲外でエラーになる
    public function test_受講期間が未入力・整数以外・範囲外でエラーになる(): void
    {
        $request = new UpdateRequest;

        // 未入力
        $requiredValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        // 整数以外
        $nonIntegerValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 'abc',
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        // 下限未満（0）
        $underMinValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 0,
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        // 上限超過（3651）
        $overMaxValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 3651,
            'default_meeting_quota' => 10,
        ], $request->rules(), $request->messages());

        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['受講期間(日)は必須です'], $requiredValidator->errors()->get('duration_days'));

        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['受講期間(日)は整数で入力してください'], $nonIntegerValidator->errors()->get('duration_days'));

        $this->assertTrue($underMinValidator->fails());
        $this->assertSame(['受講期間(日)は1〜3650の整数で入力してください'], $underMinValidator->errors()->get('duration_days'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['受講期間(日)は1〜3650の整数で入力してください'], $overMaxValidator->errors()->get('duration_days'));
    }

    // 初期付与面談回数が未入力・整数以外・範囲外でエラーになる
    public function test_初期付与面談回数が未入力・整数以外・範囲外でエラーになる(): void
    {
        $request = new UpdateRequest;

        // 未入力
        $requiredValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
        ], $request->rules(), $request->messages());

        // 整数以外
        $nonIntegerValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
            'default_meeting_quota' => 'abc',
        ], $request->rules(), $request->messages());

        // 下限未満（-1）
        $negativeValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
            'default_meeting_quota' => -1,
        ], $request->rules(), $request->messages());

        // 上限超過（1001）
        $overMaxValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
            'default_meeting_quota' => 1001,
        ], $request->rules(), $request->messages());

        $this->assertTrue($requiredValidator->fails());
        $this->assertSame(['初期付与面談回数は必須です'], $requiredValidator->errors()->get('default_meeting_quota'));

        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['初期付与面談回数は整数で入力してください'], $nonIntegerValidator->errors()->get('default_meeting_quota'));

        $this->assertTrue($negativeValidator->fails());
        $this->assertSame(['初期付与面談回数は0〜1000の整数で入力してください'], $negativeValidator->errors()->get('default_meeting_quota'));

        $this->assertTrue($overMaxValidator->fails());
        $this->assertSame(['初期付与面談回数は0〜1000の整数で入力してください'], $overMaxValidator->errors()->get('default_meeting_quota'));
    }

    // 並び順が整数以外・負数でエラーになる
    public function test_並び順が整数以外・負数でエラーになる(): void
    {
        $request = new UpdateRequest;

        // 整数以外
        $nonIntegerValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
            'default_meeting_quota' => 10,
            'sort_order' => 'abc',
        ], $request->rules(), $request->messages());

        // 負数（-1）
        $negativeValidator = Validator::make([
            'name' => 'スタンダードプラン',
            'duration_days' => 180,
            'default_meeting_quota' => 10,
            'sort_order' => -1,
        ], $request->rules(), $request->messages());

        $this->assertTrue($nonIntegerValidator->fails());
        $this->assertSame(['並び順は整数で入力してください'], $nonIntegerValidator->errors()->get('sort_order'));

        $this->assertTrue($negativeValidator->fails());
        $this->assertSame(['並び順は0以上の整数で入力してください'], $negativeValidator->errors()->get('sort_order'));
    }
}
