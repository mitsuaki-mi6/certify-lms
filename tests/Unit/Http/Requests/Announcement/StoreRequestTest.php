<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Requests\Announcement\StoreRequest;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 管理者お知らせ配信 StoreRequest の rules() / messages() を検証する Unit テスト。
 *
 * title・body・target_type・target_certification_id・target_user_id の検証を行う。
 */
class StoreRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_全受講生の有効な入力で通過する(): void
    {
        // Arrange
        $request = new StoreRequest;
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        $validator = Validator::make($data, $request->rules(), $request->messages());

        // Assert
        $this->assertTrue($request->authorize());  // 認可チェックが成功すること
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_資格指定で有効な資格_i_dを指定すると通過する(): void
    {
        // Arrange
        // 有効な資格レコードを作成
        $certification = Certification::factory()->create();
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_ユーザー指定で有効なユーザー_i_dを指定すると通過する(): void
    {
        // Arrange
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $student->id,
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_タイトルが200文字ちょうどで通過する(): void
    {
        // Arrange
        $data = $this->validPayload([
            'title' => str_repeat('あ', 200), // 上限境界値（200文字）
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_タイトルが201文字でエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'title' => str_repeat('あ', 201), // 上限超過（201文字）
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは200文字以内で入力してください'],
            $validator->errors()->get('title'),
        );
    }

    public function test_タイトルが未入力でエラーになる(): void
    {
        // Arrange
        // タイトル未指定
        $data = $this->validPayload([
            'title' => null,
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
    }

    public function test_タイトルが半角スペースのみでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'title' => '   ', // 半角スペースのみ
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
    }

    public function test_タイトルが全角スペースのみでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'title' => '  ', // 全角スペースのみ
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title'),
        );
    }

    public function test_本文が5000文字ちょうどで通過する(): void
    {
        // Arrange
        $data = $this->validPayload([
            'body' => str_repeat('あ', 5000), // 上限境界値（5000文字）
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertFalse($validator->fails()); // バリデーションが成功すること
    }

    public function test_本文が5001文字でエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'body' => str_repeat('あ', 5001), // 上限超過（5001文字）
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['本文は5000文字以内で入力してください'],
            $validator->errors()->get('body'),
        );
    }

    public function test_本文が未入力でエラーになる(): void
    {
        // Arrange
        // 本文未指定
        $data = $this->validPayload([
            'body' => null,
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_本文が半角スペースのみでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'body' => '   ', // 半角スペースのみ
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_本文が全角スペースのみでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'body' => '  ', // 全角スペースのみ
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body'),
        );
    }

    public function test_配信対象が未入力でエラーになる(): void
    {
        // Arrange
        // 配信対象未指定
        $data = $this->validPayload([
            'target_type' => null,
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['配信対象を正しく選択してください'],
            $validator->errors()->get('target_type'),
        );
    }

    public function test_配信対象が不正値でエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'target_type' => 'invalid_target', // 列挙型に存在しない値
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['The selected target type is invalid.'],
            $validator->errors()->get('target_type'),
        );
    }

    public function test_資格指定で資格_i_d未指定でエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => null, // 資格ID未指定
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['対象資格を選択してください'],
            $validator->errors()->get('target_certification_id'),
        );
    }

    public function test_資格指定で存在しない資格_i_dでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => (string) Str::ulid(), // 存在しないULID
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['指定された資格が見つかりません'],
            $validator->errors()->get('target_certification_id'),
        );
    }

    public function test_ユーザー指定でユーザー_i_d未指定でエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => null, // ユーザーID未指定
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['対象受講生を選択してください'],
            $validator->errors()->get('target_user_id'),
        );
    }

    public function test_ユーザー指定で存在しないユーザー_i_dでエラーになる(): void
    {
        // Arrange
        $data = $this->validPayload([
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => (string) Str::ulid(), // 存在しないULID
        ]);

        // Act
        $validator = $this->validate($data);

        // Assert
        $this->assertTrue($validator->fails()); // バリデーションが失敗すること
        $this->assertSame(
            ['指定された受講生が見つかりません'],
            $validator->errors()->get('target_user_id'),
        );
    }

    // 正常系ベースの入力データを組み立てる
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ], $overrides);
    }

    // StoreRequest の rules() と messages() を使ってバリデータを生成する
    /**
     * @param array<string, mixed> $data
     */
    private function validate(array $data): \Illuminate\Validation\Validator
    {
        $request = new StoreRequest;

        return Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
        );
    }
}
