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
 * 受講生メモ（enrollment_notes）削除の Feature テスト。
 *
 * 担当コーチ・管理者の物理削除、他メモの保持、受講生・担当外コーチ・
 * 論理削除済み Enrollment の 403 制御、および存在しない ID の 404 を検証する。
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_担当コーチがメモを削除しリダイレクトされる(): void
    {
        // Arrange: 担当コーチ・受講登録・削除対象メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '削除されるメモ');

        // Act: 担当コーチでメモを削除する
        $response = $this->actingAs($coach)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: リダイレクト・フラッシュ・物理削除を検証する
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを削除しました。');
        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);
    }

    public function test_管理者がメモを削除し他のメモは残る(): void
    {
        // Arrange: 管理者・受講登録・削除対象メモと残存メモを作成
        $admin = $this->createAdmin();
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $targetNote = $this->createNote($enrollment, $coach, '削除対象メモ');
        $keepNote = $this->createNote($enrollment, $coach, '残すメモ');

        // Act: 管理者がメモを削除する
        $response = $this->actingAs($admin)
            ->delete(route('enrollment-notes.destroy', $targetNote));

        // Assert: リダイレクト・フラッシュ・対象のみ削除・他メモ保持を検証する
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを削除しました。');
        $this->assertDatabaseMissing('enrollment_notes', ['id' => $targetNote->id]);
        $this->assertDatabaseHas('enrollment_notes', ['id' => $keepNote->id]);
    }

    public function test_受講生がメモを削除しようとすると403(): void
    {
        // Arrange: 受講生・コーチ・受講登録・メモを作成
        $student = $this->createStudent();
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment($student);
        $note = $this->createNote($enrollment, $coach, '削除されないメモ');

        // Act: 受講生でメモ削除を実行する
        $response = $this->actingAs($student)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: 403 となり、DB から削除されないことを検証する
        $response->assertStatus(403);
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_担当外コーチがメモを削除しようとすると403(): void
    {
        // Arrange: 担当コーチ・担当外コーチ・受講登録・メモを作成
        $assignedCoach = $this->createCoach();
        $otherCoach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $assignedCoach->id);
        $note = $this->createNote($enrollment, $assignedCoach, '担当コーチのメモ');

        // Act: 担当外コーチでメモ削除を実行する
        $response = $this->actingAs($otherCoach)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: 403 となり、DB から削除されないことを検証する
        $response->assertStatus(403);
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_論理削除済み_enrollmentのメモを削除しようとすると403(): void
    {
        // Arrange: 担当コーチと論理削除済みの受講登録・メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '削除不可メモ');
        $enrollment->delete();

        // Act: 担当コーチで論理削除済み受講登録のメモ削除を実行する
        $response = $this->actingAs($coach)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: 403 となり、DB から削除されないことを検証する
        $response->assertStatus(403);
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_存在しないメモ_i_dを指定して削除すると404となる(): void
    {
        // Arrange: 管理者と存在しない ULID を用意
        $admin = $this->createAdmin();
        $nonExistentId = (string) Str::ulid();

        // Act: 存在しないメモ ID で削除を実行する
        $response = $this->actingAs($admin)
            ->delete(route('enrollment-notes.destroy', $nonExistentId));

        // Assert: 404 が返ることを検証する
        $response->assertStatus(404);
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

    // 受講中ロールの受講生ユーザーを作成する
    private function createStudent(): User
    {
        return User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
    }

    // 公開中資格に紐づく受講登録を作成する
    private function createEnrollment(?User $student = null): Enrollment
    {
        $student ??= $this->createStudent();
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
