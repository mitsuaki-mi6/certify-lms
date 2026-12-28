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
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 個人学習目標の状態遷移（達成マーク・達成解除・再実行・画面表示）を検証する Feature テスト。
 */
class AchieveTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_未達成目標を達成マークで_achieved_at_が更新され達成済表示になる(): void
    {
        // Arrange: 現在日時を固定し、未達成の目標を作成
        Carbon::setTestNow('2026-12-28 18:33:00');
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '未達成の目標',
            'achieved_at' => null,
        ]);

        // Act: 達成マークを実行
        $response = $this->actingAs($student)
            ->post(route('enrollment-goals.markAchieved', $goal));

        // Assert: リダイレクト・フラッシュ・achieved_at 更新を確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を達成済にしました。');

        $goal->refresh();
        $this->assertNotNull($goal->achieved_at);
        $this->assertTrue($goal->achieved_at->equalTo(Carbon::now()));

        // Act & Assert: リダイレクト先の enrollments.show で達成済表示を確認
        $showResponse = $this->actingAs($student)
            ->get(route('enrollments.show', $enrollment));
        $showResponse->assertOk();
        $showResponse->assertSee('達成済');
    }

    public function test_達成済目標を達成解除で_achieved_at_が_null_になり未達成が表示になる(): void
    {
        // Arrange: 達成済みの目標を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '達成済みの目標',
            'achieved_at' => Carbon::parse('2026-12-20 10:00:00'),
        ]);

        // Act: 達成解除を実行
        $response = $this->actingAs($student)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal));

        // Assert: リダイレクト・フラッシュ・achieved_at の NULL 化を確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を未達成に戻しました。');

        $goal->refresh();
        $this->assertNull($goal->achieved_at);

        // Act & Assert: リダイレクト先の enrollments.show で未達成表示を確認
        $showResponse = $this->actingAs($student)
            ->get(route('enrollments.show', $enrollment));
        $showResponse->assertOk();
        $showResponse->assertSee('未達成');
    }

    public function test_既に達成済みの目標を再達成しても_achieved_at_が更新され正常遷移する(): void
    {
        // Arrange: 過去の達成日時を持つ目標と、新しい現在日時を用意
        $previousAchievedAt = Carbon::parse('2026-12-01 09:00:00');
        $nextAchievedAt = Carbon::parse('2026-12-28 19:00:00');
        Carbon::setTestNow($nextAchievedAt);

        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '再達成テスト目標',
            'achieved_at' => $previousAchievedAt,
        ]);

        // Act: 達成済みの目標に対して再度達成マークを実行
        $response = $this->actingAs($student)
            ->post(route('enrollment-goals.markAchieved', $goal));

        // Assert: エラーにならず正常遷移し、achieved_at が上書き更新されることを確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を達成済にしました。');

        $goal->refresh();
        $this->assertNotNull($goal->achieved_at);
        $this->assertFalse($goal->achieved_at->equalTo($previousAchievedAt));
        $this->assertTrue($goal->achieved_at->equalTo($nextAchievedAt));
    }

    public function test_既に未達成の目標を解除してもエラーにならず正常遷移する(): void
    {
        // Arrange: 未達成の目標を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '未達成解除テスト目標',
            'achieved_at' => null,
        ]);

        // Act: 未達成の目標に対して達成解除を実行
        $response = $this->actingAs($student)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal));

        // Assert: エラーにならず正常遷移し、achieved_at が NULL のままであることを確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を未達成に戻しました。');

        $goal->refresh();
        $this->assertNull($goal->achieved_at);
    }

    // テスト用の受講生・公開資格・受講登録をまとめて生成するヘルパー
    private function createEnrollmentForNewStudent(): Enrollment
    {
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        return Enrollment::query()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
            'current_term' => TermType::BasicLearning,
        ]);
    }
}
