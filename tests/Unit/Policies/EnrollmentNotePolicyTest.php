<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\TermType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use App\Policies\EnrollmentNotePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EnrollmentNotePolicy の判定を検証する Unit テスト。
 * 管理者・担当コーチ・担当外コーチ・受講生・親 Enrollment の論理削除有無や欠損時の認可可否を検証する。
 */
class EnrollmentNotePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_管理者が全操作を許可される(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        // 資格・受講登録・メモを作成
        $certification = $this->createCertificationWithCoach();
        $enrollment = $this->createEnrollment($certification);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $admin->id,
            'body' => '管理者メモ',
        ]);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 閲覧・追加・更新・削除がすべて許可されることを検証
        $this->assertTrue($policy->viewAny($admin, $enrollment));
        $this->assertTrue($policy->create($admin, $enrollment));
        $this->assertTrue($policy->update($admin, $note));
        $this->assertTrue($policy->delete($admin, $note));
    }

    public function test_担当コーチが一覧閲覧と追加を許可される(): void
    {
        // Arrange
        // 担当コーチと紐づく資格・受講登録を作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = $this->createEnrollment($certification);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 一覧閲覧と追加が許可されることを検証
        $this->assertTrue($policy->viewAny($coach, $enrollment));
        $this->assertTrue($policy->create($coach, $enrollment));
    }

    public function test_担当コーチが自分のメモの更新と削除を許可される(): void
    {
        // Arrange
        // 担当コーチと自身が作成したメモを用意
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = $this->createEnrollment($certification);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '担当コーチ自身のメモ',
        ]);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 自分のメモに対する更新・削除が許可されることを検証
        $this->assertTrue($policy->update($coach, $note));
        $this->assertTrue($policy->delete($coach, $note));
    }

    public function test_担当コーチが他コーチと管理者のメモの更新と削除を拒否される(): void
    {
        // Arrange
        // 担当コーチ・他コーチ・管理者と各メモを用意
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $otherCoach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = $this->createEnrollment($certification);

        $otherCoachNote = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $otherCoach->id,
            'body' => '他コーチのメモ',
        ]);
        $adminNote = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $admin->id,
            'body' => '管理者のメモ',
        ]);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 他者作成メモの更新・削除が拒否されることを検証
        $this->assertFalse($policy->update($coach, $otherCoachNote));
        $this->assertFalse($policy->delete($coach, $otherCoachNote));
        $this->assertFalse($policy->update($coach, $adminNote));
        $this->assertFalse($policy->delete($coach, $adminNote));
    }

    public function test_担当外コーチが一覧閲覧と追加と更新と削除を拒否される(): void
    {
        // Arrange
        // 担当割り当てのない資格と、本人が作成したメモを用意
        $otherCoach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach();
        $enrollment = $this->createEnrollment($certification);
        $ownNoteOnUnassigned = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $otherCoach->id,
            'body' => '担当外資格のメモ',
        ]);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 作成者一致でも担当外資格のため全操作が拒否されることを検証
        $this->assertFalse($policy->viewAny($otherCoach, $enrollment));
        $this->assertFalse($policy->create($otherCoach, $enrollment));
        $this->assertFalse($policy->update($otherCoach, $ownNoteOnUnassigned));
        $this->assertFalse($policy->delete($otherCoach, $ownNoteOnUnassigned));
    }

    public function test_受講生が一覧閲覧と追加と更新と削除を拒否される(): void
    {
        // Arrange
        // 受講生本人の受講登録とコーチ作成メモを用意
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = $this->createEnrollment($certification, $student);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => 'コーチメモ',
        ]);
        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 受講生は閲覧・追加・更新・削除すべて拒否されることを検証
        $this->assertFalse($policy->viewAny($student, $enrollment));
        $this->assertFalse($policy->create($student, $enrollment));
        $this->assertFalse($policy->update($student, $note));
        $this->assertFalse($policy->delete($student, $note));
    }

    public function test_親_enrollmentが論理削除済みの場合管理者含む全ロールで全操作が拒否される(): void
    {
        // Arrange
        // 各ロールのユーザーと受講登録・メモを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = $this->createEnrollment($certification, $student);
        $note = EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '論理削除前のメモ',
        ]);

        // 親 Enrollment を論理削除して最新状態を取得
        $enrollment->delete();
        $enrollment->refresh();
        $note->refresh();

        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 管理者を含む全ロールで全操作が拒否されることを検証
        foreach ([$admin, $coach, $student] as $user) {
            $this->assertFalse($policy->viewAny($user, $enrollment));
            $this->assertFalse($policy->create($user, $enrollment));
            $this->assertFalse($policy->update($user, $note));
            $this->assertFalse($policy->delete($user, $note));
        }
    }

    public function test_親_enrollmentが存在しない場合管理者含む全ロールで更新と削除が拒否される(): void
    {
        // Arrange
        // 各ロールのユーザーと、enrollment リレーションが null のメモを用意
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        $note = new EnrollmentNote;
        $note->author_id = $coach->id;
        $note->body = '親未設定メモ';
        $note->setRelation('enrollment', null);

        $policy = new EnrollmentNotePolicy;

        // Act & Assert
        // 管理者を含む全ロールで更新・削除が拒否されることを検証
        foreach ([$admin, $coach, $student] as $user) {
            $this->assertFalse($policy->update($user, $note));
            $this->assertFalse($policy->delete($user, $note));
        }
    }

    private function createCertificationWithCoach(?User $coach = null): Certification
    {
        // 公開中の資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        if ($coach !== null) {
            // 担当割り当て実行ユーザーを用意
            $assigner = User::factory()->create([
                'role' => UserRole::Admin,
                'status' => UserStatus::InProgress,
            ]);

            // 現役の担当コーチ割り当て（unassigned_at = null）を登録
            DB::table('certification_coach_assignments')->insert([
                'id' => (string) Str::ulid(),
                'certification_id' => $certification->id,
                'user_id' => $coach->id,
                'assigned_by_user_id' => $assigner->id,
                'assigned_at' => now(),
                'unassigned_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $certification;
    }

    private function createEnrollment(Certification $certification, ?User $student = null): Enrollment
    {
        // 受講生ユーザー（未指定時は受講中の受講生）を用意
        $student ??= User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 受講登録レコードを作成
        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);
    }
}
