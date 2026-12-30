<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\TermType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EnrollmentNote / Enrollment モデルの関連・削除仕様・外部キー連動削除を検証する Unit テスト。
 */
class EnrollmentNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講生メモから親の受講登録が取得できる(): void
    {
        // Arrange
        // 資格・受講生・作成者コーチ・受講登録を作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);
        $otherEnrollment = $this->createEnrollment($certification, $otherStudent);

        // 対象と別受講登録のメモを作成
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '対象受講登録のメモ',
        ]);
        EnrollmentNote::create([
            'enrollment_id' => $otherEnrollment->id,
            'author_id' => $coach->id,
            'body' => '別受講登録のメモ',
        ]);

        // Act
        // 受講生メモから親の受講登録を取得
        $parentEnrollment = $note->enrollment;

        // Assert
        // 紐づく受講登録が一致し、ULID 主キーが付与されていることを検証
        $this->assertNotNull($parentEnrollment);
        $this->assertTrue($parentEnrollment->is($enrollment));
        $this->assertTrue(Str::isUlid($note->id));
    }

    public function test_受講生メモから作成者が取得できる(): void
    {
        // Arrange
        // 資格・受講生・作成者コーチ・別コーチ・受講登録を作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);

        // 作成者を指定してメモを作成
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $author->id,
            'body' => '作成者確認用メモ',
        ]);

        // Act
        // 受講生メモから作成者を取得
        $resolvedAuthor = $note->author;

        // Assert
        // 作成者ユーザーが一致することを検証
        $this->assertNotNull($resolvedAuthor);
        $this->assertTrue($resolvedAuthor->is($author));
    }

    public function test_受講登録から紐づくメモ一覧が取得できる(): void
    {
        // Arrange
        // 資格・受講生・コーチ・受講登録を作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);

        // 作成日時をずらして複数メモを作成
        $olderNote = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '古いメモ',
        ]);
        $olderNote->forceFill(['created_at' => now()->subHour()])->save();

        $newerNote = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '新しいメモ',
        ]);
        $newerNote->forceFill(['created_at' => now()->subMinute()])->save();

        // Act
        // 受講登録からメモ一覧を取得
        $notes = $enrollment->notes()->orderByDesc('created_at')->get();

        // Assert
        // 2件取得でき、新しい順になっていることを検証
        $this->assertCount(2, $notes);
        $this->assertTrue($notes->first()->is($newerNote));
        $this->assertTrue($notes->last()->is($olderNote));
    }

    public function test_受講生メモが削除で物理削除される(): void
    {
        // Arrange
        // 資格・受講生・コーチ・受講登録・メモを作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '物理削除テスト用メモ',
        ]);

        // Act
        // メモを削除
        $note->delete();

        // Assert
        // enrollment_notes テーブルからレコードが消えていることを検証
        $this->assertDatabaseMissing('enrollment_notes', [
            'id' => $note->id,
        ]);
    }

    public function test_親の受講登録物理削除でメモも連動削除される(): void
    {
        // Arrange
        // 資格・受講生・コーチ・受講登録・メモを作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '親削除連動テスト用メモ',
        ]);

        // Act
        // 親の受講登録を物理削除
        $enrollment->forceDelete();

        // Assert
        // 外部キー CASCADE によりメモも削除されていることを検証
        $this->assertDatabaseMissing('enrollment_notes', [
            'id' => $note->id,
        ]);
    }

    public function test_作成者ユーザーの物理削除でメモも連動削除される(): void
    {
        // Arrange
        // 資格・受講生・コーチ・受講登録・メモを作成
        $certification = Certification::factory()->create();
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($certification, $student);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '作成者削除連動テスト用メモ',
        ]);

        // Act
        // 作成者ユーザーを物理削除
        $coach->forceDelete();

        // Assert
        // 外部キー CASCADE によりメモも削除されていることを検証
        $this->assertDatabaseMissing('enrollment_notes', [
            'id' => $note->id,
        ]);
    }

    private function createEnrollment(Certification $certification, User $student): Enrollment
    {
        // 受講登録レコードを作成
        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);
    }
}
