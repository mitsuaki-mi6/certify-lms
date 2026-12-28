<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\CertificationStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EnrollmentGoal モデルの表示順グローバルスコープ・リレーション・ULID 主キーを検証する Unit テスト。
 */
class EnrollmentGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_未達成が達成済より先に並ぶ(): void
    {
        // Arrange
        $enrollment = $this->createEnrollment();

        $achieved = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '達成済',
            'target_date' => '2027-01-10',
            'achieved_at' => Carbon::parse('2026-12-28 10:00:00'),
        ]);
        $unachieved = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '未達成',
            'target_date' => '2027-02-10',
            'achieved_at' => null,
        ]);

        // Act
        $ids = EnrollmentGoal::query()->pluck('id')->all();

        // Assert
        $this->assertSame([$unachieved->id, $achieved->id], $ids);
    }

    public function test_同じ達成状態なら目標期日が近い順に並ぶ(): void
    {
        // Arrange
        $enrollment = $this->createEnrollment();

        $later = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '期日遅め',
            'target_date' => '2027-03-01',
        ]);
        $earlier = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '期日早め',
            'target_date' => '2027-01-15',
        ]);

        // Act
        $ids = EnrollmentGoal::query()->pluck('id')->all();

        // Assert
        $this->assertSame([$earlier->id, $later->id], $ids);
    }

    public function test_目標期日が未設定の目標は期日ありの後ろに並ぶ(): void
    {
        // Arrange
        $enrollment = $this->createEnrollment();

        $nullDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '期日なし',
            'target_date' => null,
        ]);
        $withDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '期日あり',
            'target_date' => '2027-05-01',
        ]);

        // Act
        $ids = EnrollmentGoal::query()->pluck('id')->all();

        // Assert
        $this->assertSame([$withDate->id, $nullDate->id], $ids);
    }

    public function test_同じ期日または両方_nul_lなら作成日時が新しい順に並ぶ(): void
    {
        // Arrange
        $enrollment = $this->createEnrollment();

        $olderSameDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '同日・古い',
            'target_date' => '2027-02-01',
        ]);
        $olderSameDate->forceFill([
            'created_at' => Carbon::parse('2026-12-01 09:00:00'),
            'updated_at' => Carbon::parse('2026-12-01 09:00:00'),
        ])->saveQuietly();

        $newerSameDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => '同日・新しい',
            'target_date' => '2027-02-01',
        ]);
        $newerSameDate->forceFill([
            'created_at' => Carbon::parse('2026-12-05 09:00:00'),
            'updated_at' => Carbon::parse('2026-12-05 09:00:00'),
        ])->saveQuietly();

        $olderNullDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'NULL・古い',
            'target_date' => null,
            'achieved_at' => Carbon::parse('2026-12-28 10:00:00'),
        ]);
        $olderNullDate->forceFill([
            'created_at' => Carbon::parse('2026-12-01 09:00:00'),
            'updated_at' => Carbon::parse('2026-12-01 09:00:00'),
        ])->saveQuietly();

        $newerNullDate = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'NULL・新しい',
            'target_date' => null,
            'achieved_at' => Carbon::parse('2026-12-28 10:00:00'),
        ]);
        $newerNullDate->forceFill([
            'created_at' => Carbon::parse('2026-12-05 09:00:00'),
            'updated_at' => Carbon::parse('2026-12-05 09:00:00'),
        ])->saveQuietly();

        // Act
        $ids = EnrollmentGoal::query()->pluck('id')->all();

        // Assert
        $this->assertSame([
            $newerSameDate->id,
            $olderSameDate->id,
            $newerNullDate->id,
            $olderNullDate->id,
        ], $ids);
    }

    public function test_紐づく受講登録リレーションと_uli_d主キーが正しく取得できる(): void
    {
        // Arrange
        $enrollment = $this->createEnrollment();
        $goal = EnrollmentGoal::create([
            'enrollment_id' => $enrollment->id,
            'title' => 'リレーション確認',
        ]);

        // Act
        $fresh = $goal->fresh();

        // Assert
        $this->assertNotNull($fresh);
        $this->assertTrue(Str::isUlid($fresh->id));
        $this->assertTrue($fresh->enrollment->is($enrollment));
    }

    private function createEnrollment(): Enrollment
    {
        $student = User::factory()->student()->create();
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
        ]);
    }
}
