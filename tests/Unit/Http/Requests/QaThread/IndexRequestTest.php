<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\QaThread;

use App\Enums\QaThreadStatus;
use App\Http\Requests\QaThread\IndexRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 *  質問掲示板一覧覧 IndexRequest の rules() を検証する Unit テスト。
 *  keyword（100文字以内）・certification_id（ULID・公開中資格）・status（unresolved / resolved）・page（1以上の整数）の検証と日本語エラーメッセージが正しく機能することを検証する。
 */
class IndexRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_有効なクエリでバリデーションを通過する(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 有効なクエリパラメータを作成
        $data = [
            'keyword' => 'Laravel',
            'certification_id' => (string) Str::ulid(),
            'status' => QaThreadStatus::Unresolved->value,
            'page' => 1,
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($request->authorize());   // 認可チェックが成功すること
        $this->assertFalse($validator->fails());   // バリデーションが成功すること
    }

    public function test_クエリパラメータ未指定（空配列）で通過する(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 全てのパラメータを未指定（空配列）
        $data = [];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertFalse($validator->fails());   // バリデーションが成功すること
    }

    public function test_keywordが100文字ちょうどで通過する(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 100文字のキーワード
        $data = [
            'keyword' => str_repeat('あ', 100),
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertFalse($validator->fails());   // バリデーションが成功すること
    }

    public function test_keywordが101文字でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 101文字のキーワード
        $data = [
            'keyword' => str_repeat('あ', 101),
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['キーワードは100文字以内で入力してください'],
            $validator->errors()->get('keyword'),
        );
    }

    public function test_certification_idがULID形式でない場合エラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 存在しない資格ID（ULID形式ではない）を指定
        $data = [
            'certification_id' => 'invalid-ulid',
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['公開中の資格を選んでください'],
            $validator->errors()->get('certification_id'),
        );
    }

    public function test_statusがunresolvedまたはresolved以外でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // 存在しない status 値を指定
        $data = [
            'status' => 'invalid_status',
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['正しいステータスを選択してください'],
            $validator->errors()->get('status'),
        );
    }

    public function test_pageが0でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // page=0 値を指定
        $data = [
            'page' => 0,
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['ページ番号は1以上で入力してください'],
            $validator->errors()->get('page'),
        );
    }

    public function test_pageが負数でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // page=-1 値を指定
        $data = [
            'page' => -1,
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['ページ番号は1以上で入力してください'],
            $validator->errors()->get('page'),
        );
    }

    public function test_pageが文字列でエラーになる(): void
    {
        // Arrange
        $request = new IndexRequest();

        // page=a 値を指定
        $data = [
            'page' => 'a',
        ];

        // Act
        // バリデーションの実行
        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['ページ番号は整数で入力してください'],
            $validator->errors()->get('page'),
        );
    }
}
