<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\QaThread;

use App\Enums\CertificationStatus;
use App\Http\Requests\QaThread\StoreRequest;
use App\Models\Certification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 *  質問スレッド新規投稿 StoreRequest の rules() を検証する Unit テスト。
 *  certification_id（必須・ULID・公開中存在チェック）・title（必須・200文字以内・全角/半角空白のみ不可）・body（必須・5000文字以内・全角/半角空白のみ不可）の検証が正しく機能することを検証する。
 */
class StoreRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_有効な入力値でバリデーションを通過する(): void
    {
        // Arrange
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
            'body' => '質問の本文です。',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => str_repeat('あ', 200),
            'body' => '質問の本文です。',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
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

    public function test_データ（資格選択、タイトル、質問本文）未入力でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();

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
            ['資格は必須です'],
            $validator->errors()->get('certification_id'),
        );
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
        $this->assertSame(
            ['質問は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_certification_idがULID不正の場合エラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();
        // 資格IDに不正なULIDを指定
        $data = [
            'certification_id' => 'invalid-ulid',
            'title' => 'テストスレッドタイトル',
            'body' => '質問の本文です。',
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
            ['公開中の資格を選んでください'],
            $validator->errors()->get('certification_id'),
        );
    }

    public function test_certification_idが存在しない場合エラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();

        // 存在しない資格ID（有効なULID形式だがDBに存在しない値）を指定
        $data = [
            'certification_id' => (string) Str::ulid(),
            'title' => 'テストスレッドタイトル',
            'body' => '質問の本文です。',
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
            ['公開中の資格を選んでください'],
            $validator->errors()->get('certification_id'),
        );
    }

    public function test_certification_idが非公開資格の場合エラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 公開停止中資格を指定
        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
            'body' => '質問の本文です。',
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
            ['公開中の資格を選んでください'],
            $validator->errors()->get('certification_id'),
        );
    }

    public function test_titleが201文字でエラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => str_repeat('あ', 201),
            'body' => '質問の本文です',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => '  ',  // 半角スペースのみ
            'body' => '質問の本文です',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => '　　',  // 全角スペースのみ
            'body' => '質問の本文です',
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
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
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
            ['質問は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_bodyが全角スペースのみの場合エラーになる(): void
    {
        // Arrange
        $request = new StoreRequest();
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published->value,
        ]);

        $data = [
            'certification_id' => $certification->id,
            'title' => 'テストスレッドタイトル',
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
