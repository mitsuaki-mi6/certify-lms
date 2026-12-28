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
 * 個人学習目標の CRUD（登録・編集画面表示・更新・物理削除）を検証する Feature テスト。
 */
class CrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_受講生本人が全項目入力で目標を追加でき_enrollments_showへ戻る(): void
    {
        // Arrange: 受講中の受講生と受講登録を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;

        // Act: 全項目を入力して目標を登録
        $response = $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), [
                'title' => '第1章を完了する',
                'target_date' => '2027-02-28',
                'description' => '演習問題をすべて解く',
            ]);

        // Assert: リダイレクト・フラッシュ・DB保存内容を確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を追加しました。');

        $this->assertDatabaseHas('enrollment_goals', [
            'enrollment_id' => $enrollment->id,
            'title' => '第1章を完了する',
            'description' => '演習問題をすべて解く',
            'achieved_at' => null,
        ]);

        $goal = EnrollmentGoal::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('title', '第1章を完了する')
            ->first();
        $this->assertNotNull($goal);
        $this->assertSame('2027-02-28', $goal->target_date?->toDateString());
    }

    public function test_任意項目省略時は_null_で保存される(): void
    {
        // Arrange: 受講中の受講生と受講登録を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;

        // Act: 必須項目（title）のみで目標を登録
        $response = $this->actingAs($student)
            ->post(route('enrollments.goals.store', $enrollment), [
                'title' => '必須のみの目標',
            ]);

        // Assert: 任意項目と achieved_at が NULL で保存されることを確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を追加しました。');

        $goal = EnrollmentGoal::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('title', '必須のみの目標')
            ->first();
        $this->assertNotNull($goal);
        $this->assertNull($goal->target_date);
        $this->assertNull($goal->description);
        $this->assertNull($goal->achieved_at);
    }

    public function test_受講生本人が目標編集画面を表示でき既存値が渡される(): void
    {
        // Arrange: 受講登録と既存の目標を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '編集前タイトル',
            'target_date' => '2027-03-15',
            'description' => '編集前メモ',
        ]);

        // Act: 受講生本人で編集画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('enrollment-goals.edit', $goal));

        // Assert: 200 OK とビュー・既存値の引き渡しを確認
        $response->assertOk();
        $response->assertViewIs('enrollment-goal.edit');
        $response->assertViewHas('goal', fn (EnrollmentGoal $viewGoal): bool => $viewGoal->is($goal));
        $response->assertSee('編集前タイトル');
    }

    public function test_受講生本人が目標を更新でき_achieved_at_は変化しない(): void
    {
        // Arrange: 達成日時付きの既存目標を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $achievedAt = Carbon::parse('2026-12-20 12:30:00');
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '更新前目標',
            'target_date' => '2027-01-20',
            'description' => '更新前詳細',
            'achieved_at' => $achievedAt,
        ]);

        // Act: 目標内容を更新
        $response = $this->actingAs($student)
            ->patch(route('enrollment-goals.update', $goal), [
                'title' => '更新後目標',
                'target_date' => '2027-04-01',
                'description' => '更新後詳細',
            ]);

        // Assert: 更新内容と achieved_at が変わらないことを確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を更新しました。');

        $goal->refresh();
        $this->assertSame('更新後目標', $goal->title);
        $this->assertSame('2027-04-01', $goal->target_date?->toDateString());
        $this->assertSame('更新後詳細', $goal->description);
        $this->assertTrue($goal->achieved_at?->equalTo($achievedAt) ?? false);
    }

    public function test_受講生本人が目標を物理削除でき_db_からレコードが消える(): void
    {
        // Arrange: 削除対象の目標を作成
        $enrollment = $this->createEnrollmentForNewStudent();
        $student = $enrollment->user;
        $goal = EnrollmentGoal::query()->create([
            'enrollment_id' => $enrollment->id,
            'title' => '削除対象目標',
        ]);

        // Act: 受講生本人で目標を削除
        $response = $this->actingAs($student)
            ->delete(route('enrollment-goals.destroy', $goal));

        // Assert: リダイレクトと DB からの物理削除を確認
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', '目標を削除しました。');
        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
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
