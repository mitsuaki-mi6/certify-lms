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
 * 管理者お知らせ配信 StoreRequest の authorize() / rules() / messages() を検証する Unit テスト。
 * title・body・target_type・target_certification_id・target_user_id のルールとメッセージを検証する。
 */
class StoreRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_全受講生の有効な入力で通過する(): void
    {
        // Arrange
        // 全受講生配信の有効なリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // 認可が true かつエラーなく通過することを検証
        $this->assertTrue($request->authorize());
        $this->assertFalse($validator->fails());
    }

    public function test_資格指定で有効な資格_i_dを指定すると通過する(): void
    {
        // Arrange
        // 有効な資格レコードと資格指定のリクエストを作成
        $certification = Certification::factory()->create();
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
            'target_user_id' => null,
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

    public function test_ユーザー指定で有効なユーザー_i_dを指定すると通過する(): void
    {
        // Arrange
        // 受講中の受講生ユーザーとユーザー指定のリクエストを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_certification_id' => null,
            'target_user_id' => $student->id,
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

    public function test_タイトルが200文字ちょうどで通過する(): void
    {
        // Arrange
        // 200文字のタイトルを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => str_repeat('あ', 200),
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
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

    public function test_タイトルが201文字でエラーになる(): void
    {
        // Arrange
        // 201文字のタイトルを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => str_repeat('あ', 201),
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // title.max のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['タイトルは200文字以内で入力してください'],
            $validator->errors()->get('title')
        );
    }

    public function test_タイトルが未入力でエラーになる(): void
    {
        // Arrange
        // タイトル未入力のリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => null,
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // title.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title')
        );
    }

    public function test_タイトルが半角スペースのみでエラーになる(): void
    {
        // Arrange
        // 半角スペースのみのタイトルを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '   ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // title.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title')
        );
    }

    public function test_タイトルが全角スペースのみでエラーになる(): void
    {
        // Arrange
        // 全角スペースのみのタイトルを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '  ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // title.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['タイトルは必須です'],
            $validator->errors()->get('title')
        );
    }

    public function test_本文が5000文字ちょうどで通過する(): void
    {
        // Arrange
        // 5000文字の本文を指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => str_repeat('あ', 5000),
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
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

    public function test_本文が5001文字でエラーになる(): void
    {
        // Arrange
        // 5001文字の本文を指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => str_repeat('あ', 5001),
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // body.max のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['本文は5000文字以内で入力してください'],
            $validator->errors()->get('body')
        );
    }

    public function test_本文が未入力でエラーになる(): void
    {
        // Arrange
        // 本文未入力のリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => null,
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // body.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body')
        );
    }

    public function test_本文が半角スペースのみでエラーになる(): void
    {
        // Arrange
        // 半角スペースのみの本文を指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => '   ',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // body.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body')
        );
    }

    public function test_本文が全角スペースのみでエラーになる(): void
    {
        // Arrange
        // 全角スペースのみの本文を指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => '  ',
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // body.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['本文は必須です'],
            $validator->errors()->get('body')
        );
    }

    public function test_配信対象が未入力でエラーになる(): void
    {
        // Arrange
        // 配信対象未指定のリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => null,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // target_type.required のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['配信対象を正しく選択してください'],
            $validator->errors()->get('target_type')
        );
    }

    public function test_配信対象が不正値でエラーになる(): void
    {
        // Arrange
        // 列挙型に存在しない配信対象を指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => 'invalid_target',
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // Rule::enum のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['The selected target type is invalid.'],
            $validator->errors()->get('target_type')
        );
    }

    public function test_資格指定で資格_i_d未指定でエラーになる(): void
    {
        // Arrange
        // 資格指定で資格IDを未指定にしたリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // target_certification_id.required_if のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['対象資格を選択してください'],
            $validator->errors()->get('target_certification_id')
        );
    }

    public function test_資格指定で存在しない資格_i_dでエラーになる(): void
    {
        // Arrange
        // 存在しない資格IDを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => (string) Str::ulid(),
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // target_certification_id.exists のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['指定された資格が見つかりません'],
            $validator->errors()->get('target_certification_id')
        );
    }

    public function test_ユーザー指定でユーザー_i_d未指定でエラーになる(): void
    {
        // Arrange
        // ユーザー指定でユーザーIDを未指定にしたリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // target_user_id.required_if のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['対象受講生を選択してください'],
            $validator->errors()->get('target_user_id')
        );
    }

    public function test_ユーザー指定で存在しないユーザー_i_dでエラーになる(): void
    {
        // Arrange
        // 存在しないユーザーIDを指定したリクエストを作成
        $request = StoreRequest::create('/admin/announcements', 'POST', [
            'title' => '重要なお知らせ',
            'body' => 'お知らせの本文です。',
            'target_type' => AnnouncementTargetType::User->value,
            'target_certification_id' => null,
            'target_user_id' => (string) Str::ulid(),
        ]);

        // Act
        // バリデーションを実行
        $validator = Validator::make(
            $request->all(),
            $request->rules(),
            $request->messages()
        );

        // Assert
        // target_user_id.exists のエラーメッセージが返ることを検証
        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['指定された受講生が見つかりません'],
            $validator->errors()->get('target_user_id')
        );
    }
}
