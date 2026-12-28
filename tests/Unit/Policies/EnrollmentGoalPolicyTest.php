<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\Policies\EnrollmentGoalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EnrollmentGoalPolicy の判定を検証する Unit テスト。
 * 受講生本人のみ全操作が許可され、他受講生・コーチ・管理者および紐づく受講登録が存在しない目標は拒否されることを検証する。
 */
class EnrollmentGoalPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講生本人が目標作成を許可される(): void
    {
        // Arrange
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($student);
        $policy = new EnrollmentGoalPolicy;

        // Act
        $canCreate = $policy->create($student, $enrollment);

        // Assert
        $this->assertTrue($canCreate);
    }

    public function test_受講生本人が目標の更新_削除_達成_解除を許可される(): void
    {
        // Arrange
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($student);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'テスト目標',
            'description' => 'テスト詳細',
            'target_date' => '2027-01-31',
        ]);
        $policy = new EnrollmentGoalPolicy;

        // Act & Assert
        $this->assertTrue($policy->update($student, $goal));
        $this->assertTrue($policy->delete($student, $goal));
        $this->assertTrue($policy->markAchieved($student, $goal));
        $this->assertTrue($policy->unmarkAchieved($student, $goal));
    }

    public function test_他受講生が全操作を拒否される(): void
    {
        // Arrange
        $owner = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($owner);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '他人の目標',
        ]);
        $policy = new EnrollmentGoalPolicy;

        // Act & Assert
        $this->assertFalse($policy->create($otherStudent, $enrollment));
        $this->assertFalse($policy->update($otherStudent, $goal));
        $this->assertFalse($policy->delete($otherStudent, $goal));
        $this->assertFalse($policy->markAchieved($otherStudent, $goal));
        $this->assertFalse($policy->unmarkAchieved($otherStudent, $goal));
    }

    public function test_コーチが全操作を拒否される(): void
    {
        // Arrange
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($student);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'コーチ閲覧用目標',
        ]);
        $policy = new EnrollmentGoalPolicy;

        // Act & Assert
        $this->assertFalse($policy->create($coach, $enrollment));
        $this->assertFalse($policy->update($coach, $goal));
        $this->assertFalse($policy->delete($coach, $goal));
        $this->assertFalse($policy->markAchieved($coach, $goal));
        $this->assertFalse($policy->unmarkAchieved($coach, $goal));
    }

    public function test_管理者が全操作を拒否される(): void
    {
        // Arrange
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($student);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '管理者閲覧用目標',
        ]);
        $policy = new EnrollmentGoalPolicy;

        // Act & Assert
        $this->assertFalse($policy->create($admin, $enrollment));
        $this->assertFalse($policy->update($admin, $goal));
        $this->assertFalse($policy->delete($admin, $goal));
        $this->assertFalse($policy->markAchieved($admin, $goal));
        $this->assertFalse($policy->unmarkAchieved($admin, $goal));
    }

    public function test_紐づく受講登録が存在しない目標に対して操作系が拒否される(): void
    {
        // Arrange
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $goal = new EnrollmentGoal([
            'title' => '親Enrollmentなし目標',
        ]);
        $goal->setRelation('enrollment', null);
        $policy = new EnrollmentGoalPolicy;

        // Act & Assert
        $this->assertFalse($policy->update($student, $goal));
        $this->assertFalse($policy->delete($student, $goal));
        $this->assertFalse($policy->markAchieved($student, $goal));
        $this->assertFalse($policy->unmarkAchieved($student, $goal));
    }

    private function createEnrollment(User $student): Enrollment
    {
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
        ]);
    }
}
