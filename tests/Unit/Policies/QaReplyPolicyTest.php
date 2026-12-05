<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use App\Policies\QaReplyPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QaReplyPolicy の判定を検証する Unit テスト。
 * 受講中受講生・担当コーチ・回答投稿者本人・他人・管理者・公開停止中資格での回答操作可否が正しく機能することを検証する。
 */
class QaReplyPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講中受講生が公開中資格のスレッドに回答作成できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($student, $thread);

        // Assert
        // 回答作成が可能であることを検証
        $this->assertTrue($canCreate);
    }

    public function test_担当コーチが公開中資格のスレッドに回答作成できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 割り当て実行ユーザー（管理者など）を作成
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // コーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // コーチに担当資格を割り当て
        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($coach, $thread);

        // Assert
        // 回答作成が可能であることを検証
        $this->assertTrue($canCreate);
    }

    public function test_担当外コーチが公開中資格のスレッドに回答作成できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // コーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($coach, $thread);

        // Assert
        // 回答作成が不可能であることを検証
        $this->assertFalse($canCreate);
    }

    public function test_管理者が公開中資格のスレッドに回答作成できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($admin, $thread);

        // Assert
        // 回答作成が不可能であることを検証
        $this->assertFalse($canCreate);
    }

    public function test_非受講中ユーザーが公開中資格のスレッドに回答作成できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // 退会ユーザー(非受講生)を作成
        $withdrawnStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($withdrawnStudent, $thread);

        // Assert
        // 回答作成が不可能であることを検証
        $this->assertFalse($canCreate);
    }

    public function test_公開停止中資格のスレッドに回答作成できない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act
        // ポリシーを生成して回答作成可否を判定
        $policy = new QaReplyPolicy();
        $canCreate = $policy->create($student, $thread);

        // Assert
        // 回答作成が不可能であることを検証
        $this->assertFalse($canCreate);
    }

    public function test_公開停止中資格のスレッドの回答を更新できない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答更新可否を判定
        $policy = new QaReplyPolicy();
        $canUpdate = $policy->update($student, $reply);

        // Assert
        // 回答更新が不可能であることを検証
        $this->assertFalse($canUpdate);
    }

    public function test_公開停止中資格のスレッドの回答を削除できない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答削除可否を判定
        $policy = new QaReplyPolicy();
        $canDelete = $policy->delete($student, $reply);

        // Assert
        // 回答削除が不可能であることを検証
        $this->assertFalse($canDelete);
    }

    public function test_回答投稿者本人が自身の回答を更新できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答更新可否を判定
        $policy = new QaReplyPolicy();
        $canUpdate = $policy->update($student, $reply);

        // Assert
        // 回答更新が可能であることを検証
        $this->assertTrue($canUpdate);
    }

    public function test_回答投稿者本人が自身の回答を削除できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答削除可否を判定
        $policy = new QaReplyPolicy();
        $canDelete = $policy->delete($student, $reply);

        // Assert
        // 回答削除が可能であることを検証
        $this->assertTrue($canDelete);
    }

    public function test_回答投稿者以外のユーザーが他人の回答を更新できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);
        // 回答投稿者以外の受講中の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // ポリシーを生成して回答更新可否を判定
        $policy = new QaReplyPolicy();
        $canUpdate = $policy->update($otherStudent, $reply);

        // Assert
        // 回答更新が不可能であることを検証
        $this->assertFalse($canUpdate);
    }

    public function test_回答投稿者以外のユーザーが他人の回答を削除できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);
        // 回答投稿者以外の受講中の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // ポリシーを生成して回答削除可否を判定
        $policy = new QaReplyPolicy();
        $canDelete = $policy->delete($otherStudent, $reply);

        // Assert
        // 回答削除が不可能であることを検証
        $this->assertFalse($canDelete);
    }

    public function test_管理者は回答を更新できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答更新可否を判定
        $policy = new QaReplyPolicy();
        $canUpdate = $policy->update($admin, $reply);

        // Assert
        // 回答更新が不可能であることを検証
        $this->assertFalse($canUpdate);
    }

    public function test_管理者は回答を削除できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 回答テーブル（qa_replies）のレコードを作成
        $reply = $thread->replies()->create([
            'user_id' => $student->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        // ポリシーを生成して回答削除可否を判定
        $policy = new QaReplyPolicy();
        $canDelete = $policy->delete($admin, $reply);

        // Assert
        // 回答削除が可能であることを検証
        $this->assertTrue($canDelete);
    }
}
