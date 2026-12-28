<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\TermType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Enrollment 削除時の enrollment_goals 連動削除（CASCADE / SoftDeletes）を検証する Feature テスト。
 */
class CascadeDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_親_enrollment_を物理削除すると配下の目標も一括物理削除され_他の目標は残る(): void
    {
        // Arrange: 削除対象の受講登録（目標2件）と、比較用の別受講登録（目標1件）を作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $certificationA = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $certificationB = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        $targetEnrollment = Enrollment::query()->create([
            'user_id' => $student->id,
            'certification_id' => $certificationA->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);
        $otherEnrollment = Enrollment::query()->create([
            'user_id' => $student->id,
            'certification_id' => $certificationB->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);

        $goal1 = EnrollmentGoal::query()->create([
            'enrollment_id' => $targetEnrollment->id,
            'title' => '削除対象目標1',
        ]);
        $goal2 = EnrollmentGoal::query()->create([
            'enrollment_id' => $targetEnrollment->id,
            'title' => '削除対象目標2',
            'achieved_at' => now(),
        ]);
        $otherGoal = EnrollmentGoal::query()->create([
            'enrollment_id' => $otherEnrollment->id,
            'title' => '残すべき目標',
        ]);

        // Act: 親 Enrollment を物理削除
        $targetEnrollment->forceDelete();

        // Assert: 親と配下の目標が物理削除され、他の目標は残ることを確認
        $this->assertDatabaseMissing('enrollments', ['id' => $targetEnrollment->id]);
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal1->id]);
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal2->id]);
        $this->assertDatabaseHas('enrollment_goals', ['id' => $otherGoal->id]);
    }

    public function test_親_enrollment_を論理削除しても配下の目標は残る(): void
    {
        // Arrange: 受講登録と配下の目標を作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $enrollment = Enrollment::query()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '論理削除後も残る目標',
        ]);

        // Act: 親 Enrollment を論理削除
        $enrollment->delete();

        // Assert: Enrollment は論理削除され、配下の目標は DB に残ることを確認
        $this->assertSoftDeleted('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
    }
}
