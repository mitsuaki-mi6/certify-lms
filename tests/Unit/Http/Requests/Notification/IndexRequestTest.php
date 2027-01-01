<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Notification;

use App\Http\Requests\Notification\IndexRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * IndexRequest の入力検証およびフォールバックを検証する Unit テスト。
 * tab（all / unread およびフォールバック）と page（整数・1以上）のルールを検証する。
 */
class IndexRequestTest extends TestCase
{
    public function test_タブ未指定でバリデーションを通過する(): void
    {
        // Arrange
        // クエリパラメータ未指定の IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', []);

        // Act
        // prepareForValidation 相当の補正を反映してバリデーションを実行
        $request->setContainer($this->app);
        $prepare = \Closure::bind(
            static function (IndexRequest $req): void {
                $req->prepareForValidation();
            },
            null,
            IndexRequest::class
        );
        $prepare($request);
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // エラーなく通過することを検証
        $this->assertFalse($validator->fails());
    }

    public function test_有効なtab指定でバリデーションを通過する(): void
    {
        // Arrange
        // 有効な tab（unread）を指定した IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', [
            'tab' => 'unread',
        ]);

        // Act
        // 補正を反映してバリデーションを実行
        $request->setContainer($this->app);
        $prepare = \Closure::bind(
            static function (IndexRequest $req): void {
                $req->prepareForValidation();
            },
            null,
            IndexRequest::class
        );
        $prepare($request);
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // 通過し、tab が unread のままであることを検証
        $this->assertFalse($validator->fails());
        $this->assertSame('unread', $request->input('tab'));
    }

    public function test_不正なtab指定でallにフォールバックして通過する(): void
    {
        // Arrange
        // 不正な tab 値を指定した IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', [
            'tab' => 'invalid',
        ]);

        // Act
        // 補正を反映してバリデーションを実行
        $request->setContainer($this->app);
        $prepare = \Closure::bind(
            static function (IndexRequest $req): void {
                $req->prepareForValidation();
            },
            null,
            IndexRequest::class
        );
        $prepare($request);
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // エラーにならず all にフォールバックされることを検証
        $this->assertFalse($validator->fails());
        $this->assertSame('all', $request->input('tab'));
    }

    public function test_有効なpage指定でバリデーションを通過する(): void
    {
        // Arrange
        // 有効な page 番号を指定した IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', [
            'page' => '2',
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // エラーなく通過することを検証
        $this->assertFalse($validator->fails());
    }

    public function test_不正なpage指定でバリデーションエラーになる(): void
    {
        // Arrange
        // 文字列の page を指定した IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', [
            'page' => 'abc',
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // page.integer のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['ページ番号は整数で入力してください'],
            $validator->errors()->get('page')
        );
    }

    public function test_pageが0以下でバリデーションエラーになる(): void
    {
        // Arrange
        // 0 を指定した IndexRequest を作成
        $request = IndexRequest::create('/notifications', 'GET', [
            'page' => '0',
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // page.min のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['ページ番号は1以上で入力してください'],
            $validator->errors()->get('page')
        );
    }
}
