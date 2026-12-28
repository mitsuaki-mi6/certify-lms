<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 個人学習目標エンドポイントの認証・認可・404・受講停止制限を検証する Feature テスト。
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証でアクセスするとログイン画面へリダイレクト_全エンドポイント(): void
    {
        // Arrange
        $owner = User::factory()->student()->create();
        $enrollment = $this->createEnrollment($owner);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '既存目標',
        ]);

        // Act
        $storeResponse = $this->post(route('enrollments.goals.store', $enrollment), [
            'title' => '未認証追加目標',
        ]);
        $editResponse = $this->get(route('enrollment-goals.edit', $goal));
        $updateResponse = $this->patch(route('enrollment-goals.update', $goal), [
            'title' => '未認証更新目標',
        ]);
        $destroyResponse = $this->delete(route('enrollment-goals.destroy', $goal));
        $achieveResponse = $this->post(route('enrollment-goals.markAchieved', $goal));
        $unachieveResponse = $this->delete(route('enrollment-goals.unmarkAchieved', $goal));

        // Assert
        $storeResponse->assertRedirect(route('login'));
        $editResponse->assertRedirect(route('login'));
        $updateResponse->assertRedirect(route('login'));
        $destroyResponse->assertRedirect(route('login'));
        $achieveResponse->assertRedirect(route('login'));
        $unachieveResponse->assertRedirect(route('login'));

        $this->assertDatabaseMissing('enrollment_goals', ['title' => '未認証追加目標']);
        $this->assertDatabaseHas('enrollment_goals', [
            'id' => $goal->id,
            'title' => '既存目標',
            'achieved_at' => null,
        ]);
    }

    public function test_他受講生が全エンドポイントアクセス時403(): void
    {
        // Arrange
        $owner = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $enrollment = $this->createEnrollment($owner);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '他人の目標',
        ]);

        // Act & Assert
        $this->actingAs($otherStudent)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '不正追加'])
            ->assertStatus(403);
        $this->actingAs($otherStudent)
            ->get(route('enrollment-goals.edit', $goal))
            ->assertStatus(403);
        $this->actingAs($otherStudent)
            ->patch(route('enrollment-goals.update', $goal), ['title' => '不正更新'])
            ->assertStatus(403);
        $this->actingAs($otherStudent)
            ->delete(route('enrollment-goals.destroy', $goal))
            ->assertStatus(403);
        $this->actingAs($otherStudent)
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertStatus(403);
        $this->actingAs($otherStudent)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertStatus(403);

        $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_コーチが全エンドポイントアクセス時403(): void
    {
        // Arrange
        $owner = User::factory()->student()->create();
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($owner);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'コーチ閲覧用目標',
        ]);

        // Act & Assert
        $this->actingAs($coach)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => 'コーチ追加'])
            ->assertStatus(403);
        $this->actingAs($coach)
            ->get(route('enrollment-goals.edit', $goal))
            ->assertStatus(403);
        $this->actingAs($coach)
            ->patch(route('enrollment-goals.update', $goal), ['title' => 'コーチ更新'])
            ->assertStatus(403);
        $this->actingAs($coach)
            ->delete(route('enrollment-goals.destroy', $goal))
            ->assertStatus(403);
        $this->actingAs($coach)
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertStatus(403);
        $this->actingAs($coach)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertStatus(403);
    }

    public function test_管理者が全エンドポイントアクセス時403(): void
    {
        // Arrange
        $owner = User::factory()->student()->create();
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $enrollment = $this->createEnrollment($owner);
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '管理者閲覧用目標',
        ]);

        // Act & Assert
        $this->actingAs($admin)
            ->post(route('enrollments.goals.store', $enrollment), ['title' => '管理者追加'])
            ->assertStatus(403);
        $this->actingAs($admin)
            ->get(route('enrollment-goals.edit', $goal))
            ->assertStatus(403);
        $this->actingAs($admin)
            ->patch(route('enrollment-goals.update', $goal), ['title' => '管理者更新'])
            ->assertStatus(403);
        $this->actingAs($admin)
            ->delete(route('enrollment-goals.destroy', $goal))
            ->assertStatus(403);
        $this->actingAs($admin)
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertStatus(403);
        $this->actingAs($admin)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertStatus(403);
    }

    public function test_存在しない目標_i_dで編集_更新_削除_達成_解除アクセス時404(): void
    {
        // Arrange
        $student = User::factory()->student()->create();
        $missingId = '01J00000000000000000000000';

        // Act & Assert
        $this->actingAs($student)
            ->get(route('enrollment-goals.edit', $missingId))
            ->assertStatus(404);
        $this->actingAs($student)
            ->patch(route('enrollment-goals.update', $missingId), ['title' => '更新'])
            ->assertStatus(404);
        $this->actingAs($student)
            ->delete(route('enrollment-goals.destroy', $missingId))
            ->assertStatus(404);
        $this->actingAs($student)
            ->post(route('enrollment-goals.markAchieved', $missingId))
            ->assertStatus(404);
        $this->actingAs($student)
            ->delete(route('enrollment-goals.unmarkAchieved', $missingId))
            ->assertStatus(404);
    }

    public function test_受講停止状態の受講生は403(): void
    {
        // Arrange
        $inactiveStatuses = [
            UserStatus::Graduated,
            UserStatus::Withdrawn,
            UserStatus::Invited,
        ];

        foreach ($inactiveStatuses as $status) {
            $student = User::factory()->create([
                'role' => UserRole::Student,
                'status' => $status,
            ]);
            $enrollment = $this->createEnrollment($student);
            $goal = EnrollmentGoal::create([
                'enrollment_id' => $enrollment->id,
                'title' => '停止中目標',
            ]);

            // Act & Assert
            $this->actingAs($student)
                ->post(route('enrollments.goals.store', $enrollment), ['title' => '追加'])
                ->assertStatus(403);
            $this->actingAs($student)
                ->get(route('enrollment-goals.edit', $goal))
                ->assertStatus(403);
            $this->actingAs($student)
                ->patch(route('enrollment-goals.update', $goal), ['title' => '更新'])
                ->assertStatus(403);
            $this->actingAs($student)
                ->delete(route('enrollment-goals.destroy', $goal))
                ->assertStatus(403);
            $this->actingAs($student)
                ->post(route('enrollment-goals.markAchieved', $goal))
                ->assertStatus(403);
            $this->actingAs($student)
                ->delete(route('enrollment-goals.unmarkAchieved', $goal))
                ->assertStatus(403);
        }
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
