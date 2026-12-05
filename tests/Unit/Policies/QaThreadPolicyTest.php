<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use App\Policies\QaThreadPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QaThreadPolicy の判定を検証する Unit テスト。
 * 受講中受講生・担当コーチ・他受講生・担当外コーチ・管理者・非受講中ユーザーごとの認可判定および公開停止中資格の制御が正しく機能することを検証する。
 */
class QaThreadPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講中受講生が公開中資格のスレッド一覧・詳細を閲覧できる(): void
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
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($student, $certification);
        $canView = $policy->view($student, $thread);

        // Assert
        // 一覧・詳細の閲覧が可能であることを検証
        $this->assertTrue($canViewAny);
        $this->assertTrue($canView);
    }

    public function test_担当コーチが担当資格のスレッド一覧・詳細を閲覧できる(): void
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
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($coach, $certification);
        $canView = $policy->view($coach, $thread);

        // Assert
        // 一覧・詳細の閲覧が可能であることを検証
        $this->assertTrue($canViewAny);
        $this->assertTrue($canView);
    }

    public function test_担当外コーチがスレッド一覧は閲覧可、詳細は閲覧できない(): void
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
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($coach, $certification);
        $canView = $policy->view($coach, $thread);

        // Assert
        // 一覧の閲覧が可能であることを検証
        $this->assertTrue($canViewAny);
        // 詳細の閲覧が不可能であることを検証
        $this->assertFalse($canView);
    }

    public function test_管理者がスレッド一覧・詳細を閲覧できない(): void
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
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($admin, $certification);
        $canView = $policy->view($admin, $thread);

        // Assert
        // 一覧・詳細の閲覧が不可能であることを検証
        $this->assertFalse($canViewAny);
        $this->assertFalse($canView);
    }

    public function test_非受講中ユーザーがスレッド一覧・詳細を閲覧できない(): void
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
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($withdrawnStudent, $certification);
        $canView = $policy->view($withdrawnStudent, $thread);

        // Assert
        // 一覧・詳細の閲覧が不可能であることを検証
        $this->assertFalse($canViewAny);
        $this->assertFalse($canView);
    }

    public function test_受講中受講生が公開中資格でスレッド作成できる(): void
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

        // Act
        // ポリシーを生成して質問スレッド作成可否を判定
        $policy = new QaThreadPolicy();
        $canCreate = $policy->create($student, $certification);

        // Assert
        // 質問スレッド作成が可能であることを検証
        $this->assertTrue($canCreate);
    }

    public function test_コーチ・管理者・非受講中ユーザーがスレッド作成できない(): void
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
        // コーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // 非受講中ユーザーを作成
        $withdrawnStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        // Act
        // ポリシーを生成して質問スレッド作成可否を判定
        $policy = new QaThreadPolicy();
        $canCreate1 = $policy->create($admin, $certification);
        $canCreate2 = $policy->create($coach, $certification);
        $canCreate3 = $policy->create($withdrawnStudent, $certification);

        // Assert
        // 質問スレッド作成が不可能であることを検証
        $this->assertFalse($canCreate1);
        $this->assertFalse($canCreate2);
        $this->assertFalse($canCreate3);
    }

    public function test_公開停止中資格のスレッドは一覧は閲覧可、詳細閲覧・作成・更新・削除・解決切替ができない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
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
        // 解決済み質問テーブル（qa_threads）のレコードを作成
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みテスト質問タイトル',
            'body' => '解決済みテスト質問本文',
            'status' => 'resolved',
        ]);

        // Act
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canViewAny = $policy->viewAny($student);
        $canView = $policy->view($student, $thread);
        // ポリシーを生成して質問スレッド作成可否を判定
        $canCreate = $policy->create($student, $certification);
        // ポリシーを生成して質問スレッド更新可否を判定
        $canUpdate = $policy->update($student, $thread);
        // ポリシーを生成して質問スレッド削除可否を判定
        $canDelete = $policy->delete($student, $thread);
        // ポリシーを生成して質問スレッド解決切替可否を判定
        $canResolve = $policy->resolve($student, $thread);
        $canUnresolve = $policy->unresolve($student, $resolvedThread);

        // Assert
        // 質問スレッド閲覧可能であることを検証
        $this->assertTrue($canViewAny);
        // 質問スレッド詳細閲覧・作成・更新・削除・解決切替が不可能であることを検証
        $this->assertFalse($canView);
        $this->assertFalse($canCreate);
        $this->assertFalse($canUpdate);
        $this->assertFalse($canDelete);
        $this->assertFalse($canResolve);
        $this->assertFalse($canUnresolve);
    }

    public function test_スレッド投稿者本人が自身のスレッドを更新できる(): void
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

        // Act
        // 質問スレッド更新可否を判定
        $policy = new QaThreadPolicy();
        $canUpdate = $policy->update($student, $thread);

        // Assert
        // 質問スレッドの更新が可能であることを検証
        $this->assertTrue($canUpdate);
    }

    public function test_投稿者以外のユーザーが他人のスレッドを更新できない(): void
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
        // 質問投稿者以外の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act
        // 質問スレッド更新可否を判定
        $policy = new QaThreadPolicy();
        $canUpdate = $policy->update($otherStudent, $thread);

        // Assert
        // 質問スレッドの更新が不可能であることを検証
        $this->assertFalse($canUpdate);
    }

    public function test_スレッド投稿者本人が自身のスレッドを解決済みにできる(): void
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

        // Act
        // ポリシーを生成して質問スレッド解決切替可否を判定
        $policy = new QaThreadPolicy();
        $canResolve = $policy->resolve($student, $thread);

        // Assert
        // 質問スレッドの解決が可能であることを検証
        $this->assertTrue($canResolve);
    }

    public function test_スレッド投稿者本人が自身のスレッドを未解決に戻せる(): void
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
        // 解決済み質問テーブル（qa_threads）のレコードを作成
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みテスト質問タイトル',
            'body' => '解決済みテスト質問本文',
            'status' => 'resolved',
        ]);

        // Act
        // ポリシーを生成して質問スレッド未解決切替可否を判定
        $policy = new QaThreadPolicy();
        $canUnresolve = $policy->unresolve($student, $resolvedThread);

        // Assert
        // 質問スレッドの未解決が可能であることを検証
        $this->assertTrue($canUnresolve);
    }

    public function test_投稿者以外のユーザーが他人のスレッドを解決・未解決切替できない(): void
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
        // 質問投稿者以外の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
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
        // 解決済み質問テーブル（qa_threads）のレコードを作成
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みテスト質問タイトル',
            'body' => '解決済みテスト質問本文',
            'status' => 'resolved',
        ]);

        // Act
        $policy = new QaThreadPolicy();
        // ポリシーを生成して質問スレッド解決切替可否を判定
        $canResolve = $policy->resolve($otherStudent, $thread);
        $canUnresolve = $policy->unresolve($otherStudent, $resolvedThread);

        // Assert
        // 質問スレッド解決切替が不可能であることを検証
        $this->assertFalse($canResolve);
        $this->assertFalse($canUnresolve);
    }

    public function test_投稿者本人が削除できる(): void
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

        // Act
        $policy = new QaThreadPolicy();
        // ポリシーを生成して質問スレッド削除可否を判定
        $canDelete = $policy->delete($student, $thread);

        // Assert
        // 質問スレッド削除が可能であることを検証
        $this->assertTrue($canDelete);
    }

    public function test_投稿者以外のユーザーが他人のスレッドを削除できない(): void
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
        // 質問投稿者以外の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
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
        $policy = new QaThreadPolicy();
        // ポリシーを生成して質問スレッド削除可否を判定
        $canDelete = $policy->delete($otherStudent, $thread);

        // Assert
        // 質問スレッド削除が不可能であることを検証
        $this->assertFalse($canDelete);
    }

    public function test_担当コーチが公開停止中資格のスレッド詳細を閲覧できない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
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
        // ポリシーを生成してスレッド詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        $canView = $policy->view($coach, $thread);

        // Assert
        // スレッド詳細の閲覧が不可能であることを検証
        $this->assertFalse($canView);
    }

    public function test_非受講中ユーザーがスレッド更新・削除・解決切替できない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 非受講中ユーザーを作成（自分が投稿者でもステータスが InProgress 以外なら不可）
        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $withdrawnUser->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // 解決済み質問テーブル（qa_threads）のレコードを作成
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $withdrawnUser->id,
            'title' => '解決済みテスト質問タイトル',
            'body' => '解決済みテスト質問本文',
            'status' => 'resolved',
        ]);

        // Act
        // ポリシーを生成してスレッド一覧・詳細の閲覧可否を判定
        $policy = new QaThreadPolicy();
        // ポリシーを生成して質問スレッド更新可否を判定
        $canUpdate = $policy->update($withdrawnUser, $thread);
        // ポリシーを生成して質問スレッド削除可否を判定
        $canDelete = $policy->delete($withdrawnUser, $thread);
        // ポリシーを生成して質問スレッド解決切替可否を判定
        $canResolve = $policy->resolve($withdrawnUser, $thread);
        $canUnresolve = $policy->unresolve($withdrawnUser, $resolvedThread);

        // Assert
        // 更新・削除・解決切替が不可能であることを検証
        $this->assertFalse($canUpdate);
        $this->assertFalse($canDelete);
        $this->assertFalse($canResolve);
        $this->assertFalse($canUnresolve);
    }

    public function test_管理者がスレッドを削除できる（公開資格）(): void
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
        // ポリシーを生成して質問スレッド削除可否を判定
        $policy = new QaThreadPolicy();
        $canDelete = $policy->delete($admin, $thread);

        // Assert
        // 削除が可能であることを検証
        $this->assertTrue($canDelete);
    }

    public function test_管理者がスレッドを削除できる（非公開資格）(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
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
        // ポリシーを生成して質問スレッド削除可否を判定
        $policy = new QaThreadPolicy();
        $canDelete = $policy->delete($admin, $thread);

        // Assert
        // 削除が可能であることを検証
        $this->assertTrue($canDelete);
    }

    public function test_管理者がスレッド更新・解決切替できない(): void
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
        // 解決済み質問テーブル（qa_threads）のレコードを作成
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みテスト質問タイトル',
            'body' => '解決済みテスト質問本文',
            'status' => 'resolved',
        ]);

        // Act
        $policy = new QaThreadPolicy();
        // ポリシーを生成して質問スレッド更新可否を判定
        $canUpdate = $policy->update($admin, $thread);
        // ポリシーを生成して質問スレッド解決切替可否を判定
        $canResolve = $policy->resolve($admin, $thread);
        $canUnresolve = $policy->unresolve($admin, $resolvedThread);

        // Assert
        // 質問スレッド更新・解決切替が不可能であることを検証
        $this->assertFalse($canUpdate);
        $this->assertFalse($canResolve);
        $this->assertFalse($canUnresolve);
    }
}
