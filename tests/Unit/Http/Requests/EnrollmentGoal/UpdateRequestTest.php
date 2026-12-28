<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\EnrollmentGoal;

use App\Http\Requests\EnrollmentGoal\UpdateRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * EnrollmentGoal\UpdateRequest のバリデーションルール・メッセージを検証する Unit テスト。
 */
class UpdateRequestTest extends TestCase
{
    public function test_全項目が有効な値で通過する(): void
    {
        // Arrange
        $request = new UpdateRequest;
        $data = [
            'title' => str_repeat('あ', 100),
            'target_date' => '2027-03-31',
            'description' => str_repeat('い', 1000),
        ];

        // Act
        $validator = Validator::make($data, $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($validator->passes());
    }

    public function test_必須項目のみ入力し任意項目省略または_null_で通過する(): void
    {
        // Arrange
        $request = new UpdateRequest;

        // Act
        $omittedValidator = Validator::make(
            ['title' => '第1章を完了する'],
            $request->rules(),
            $request->messages()
        );
        $nullValidator = Validator::make(
            [
                'title' => '第1章を完了する',
                'target_date' => null,
                'description' => null,
            ],
            $request->rules(),
            $request->messages()
        );

        // Assert
        $this->assertTrue($omittedValidator->passes());
        $this->assertTrue($nullValidator->passes());
    }

    public function test_title_が未入力でエラー(): void
    {
        // Arrange
        $request = new UpdateRequest;

        // Act
        $validator = Validator::make([], $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(['タイトルは必須です'], $validator->errors()->get('title'));
    }

    public function test_title_が101文字以上でエラー(): void
    {
        // Arrange
        $request = new UpdateRequest;
        $data = [
            'title' => str_repeat('あ', 101),
        ];

        // Act
        $validator = Validator::make($data, $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['タイトルは100文字以内で入力してください'],
            $validator->errors()->get('title')
        );
    }

    public function test_target_date_が不正な日付形式でエラー(): void
    {
        // Arrange
        $request = new UpdateRequest;
        $data = [
            'title' => '有効なタイトル',
            'target_date' => 'not-a-date',
        ];

        // Act
        $validator = Validator::make($data, $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['有効な日付を入力してください'],
            $validator->errors()->get('target_date')
        );
    }

    public function test_description_が1001文字以上でエラー(): void
    {
        // Arrange
        $request = new UpdateRequest;
        $data = [
            'title' => '有効なタイトル',
            'description' => str_repeat('あ', 1001),
        ];

        // Act
        $validator = Validator::make($data, $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['詳細は1000文字以内で入力してください'],
            $validator->errors()->get('description')
        );
    }
}
