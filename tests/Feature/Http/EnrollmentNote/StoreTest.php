<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 受講生メモ（enrollment_notes）登録の Feature テスト。
 *
 * 担当コーチ・管理者の登録正常系、DB 保存、フラッシュ表示、
 * リダイレクト、および詳細画面一覧の created_at 降順を検証する。
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_担当コーチがメモを追加しリダイレクトされる(): void
    {
        // Arrange: 担当コーチ・受講登録を作成し、資格へ割り当てる
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);

        // Act: 担当コーチでメモを登録する
        $response = $this->actingAs($coach)
            ->post(route('enrollments.notes.store', $enrollment), [
                'body' => '担当コーチが追加したメモです',
            ]);

        // Assert: リダイレクト・フラッシュ・DB 保存を検証する
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを追加しました。');
        $this->assertDatabaseHas('enrollment_notes', [
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '担当コーチが追加したメモです',
        ]);
    }

    public function test_管理者がメモを追加しリダイレクトされる(): void
    {
        // Arrange: 管理者と受講登録を作成
        $admin = $this->createAdmin();
        $enrollment = $this->createEnrollment();

        // Act: 管理者でメモを登録する
        $response = $this->actingAs($admin)
            ->post(route('enrollments.notes.store', $enrollment), [
                'body' => '管理者が追加したメモです',
            ]);

        // Assert: リダイレクト・フラッシュ・author_id 保存を検証する
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを追加しました。');
        $this->assertDatabaseHas('enrollment_notes', [
            'enrollment_id' => $enrollment->id,
            'author_id' => $admin->id,
            'body' => '管理者が追加したメモです',
        ]);
    }

    public function test_詳細画面のメモ一覧がcreated_at降順で表示される(): void
    {
        // Arrange: 担当コーチ・受講登録・作成日時の異なる複数メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);

        $olderNote = $this->createNote($enrollment, $coach, '古いメモ本文');
        $olderNote->forceFill([
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ])->save();

        $newerNote = $this->createNote($enrollment, $coach, '新しいメモ本文');
        $newerNote->forceFill([
            'created_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ])->save();

        // Act: 担当コーチで受講登録詳細画面を表示する
        $response = $this->actingAs($coach)
            ->get(route('enrollments.show', $enrollment));

        // Assert: 新しいメモが古いメモより先に表示されることを検証する
        $response->assertOk();
        $response->assertSeeInOrder([
            '新しいメモ本文',
            '古いメモ本文',
        ]);
    }

    // 管理者ユーザーを作成する
    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
    }

    // 受講中ロールのコーチユーザーを作成する
    private function createCoach(): User
    {
        return User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
    }

    // 公開中資格に紐づく受講登録を作成する
    private function createEnrollment(): Enrollment
    {
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
            'started_at' => now(),
        ]);
    }

    // 受講登録に紐づくメモを作成する
    private function createNote(Enrollment $enrollment, User $author, string $body): EnrollmentNote
    {
        return EnrollmentNote::create([
            'enrollment_id' => $enrollment->id,
            'author_id' => $author->id,
            'body' => $body,
        ]);
    }

    // 資格へ担当コーチを割り当てる
    private function assignCoach(string $certificationId, string $coachId): void
    {
        $assigner = $this->createAdmin();

        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certificationId,
            'user_id' => $coachId,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
        ]);
    }
}
