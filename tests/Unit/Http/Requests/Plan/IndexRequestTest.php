<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Plan;

use App\Http\Requests\Plan\IndexRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Plan\IndexRequest の単体テスト。
 * keyword / status のバリデーションと日本語エラーメッセージを検証する。
 */
class IndexRequestTest extends TestCase
{
    // keyword・status が未指定（空）でバリデーションを通過する
    public function test_keyword・status_が未指定（空）でバリデーションを通過する(): void
    {
        // FormRequest からルールを取得
        $request = new IndexRequest;
        $validator = Validator::make([], $request->rules(), $request->messages());

        $this->assertFalse($validator->fails());
    }

    // keyword が100文字以内でバリデーションを通過する
    public function test_keyword_が100文字以内でバリデーションを通過する(): void
    {
        $request = new IndexRequest;
        $keyword = str_repeat('あ', 100);

        $validator = Validator::make(
            ['keyword' => $keyword],
            $request->rules(),
            $request->messages()
        );

        $this->assertFalse($validator->fails());
    }

    // keyword が101文字以上でエラーになり日本語メッセージが返る
    public function test_keyword_が101文字以上でエラーになり日本語メッセージが返る(): void
    {
        $request = new IndexRequest;
        $keyword = str_repeat('あ', 101);

        $validator = Validator::make(
            ['keyword' => $keyword],
            $request->rules(),
            $request->messages()
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['キーワードは100文字以内で入力してください'],
            $validator->errors()->get('keyword')
        );
    }

    // keyword が文字列以外でエラーになる
    public function test_keyword_が文字列以外でエラーになる(): void
    {
        $request = new IndexRequest;

        $validator = Validator::make(
            ['keyword' => ['invalid']],
            $request->rules(),
            $request->messages()
        );

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('keyword'));
    }

    // status が draft / published / archived で通過する
    public function test_status_が_draft_published_archived_で通過する(): void
    {
        $request = new IndexRequest;

        foreach (['draft', 'published', 'archived'] as $status) {
            $validator = Validator::make(
                ['status' => $status],
                $request->rules(),
                $request->messages()
            );

            $this->assertFalse($validator->fails());
        }
    }

    // status が不正な値でエラーになり日本語メッセージが返る
    public function test_status_が不正な値でエラーになり日本語メッセージが返る(): void
    {
        $request = new IndexRequest;

        $validator = Validator::make(
            ['status' => 'invalid_status'],
            $request->rules(),
            $request->messages()
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['正しいステータスを選択してください'],
            $validator->errors()->get('status')
        );
    }
}
