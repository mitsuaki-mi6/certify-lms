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
 * 受講生メモ（enrollment_notes）更新の Feature テスト。
 *
 * 担当コーチの編集画面表示・更新リダイレクト、および管理者の更新時に
 * author_id が維持されることを検証する。
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_担当コーチがメモ編集画面を表示でき既存本文が含まれる(): void
    {
        // Arrange: 担当コーチ・受講登録・既存メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '編集画面に表示される既存メモ');

        // Act: 担当コーチでメモ編集画面へアクセスする
        $response = $this->actingAs($coach)
            ->get(route('enrollment-notes.edit', $note));

        // Assert: 200 OK と既存本文の表示を検証する
        $response->assertOk();
        $response->assertSee('編集画面に表示される既存メモ');
    }

    public function test_担当コーチがメモを更新しリダイレクトされる(): void
    {
        // Arrange: 担当コーチ・受講登録・既存メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '更新前のメモ本文');

        // Act: 担当コーチでメモを更新する
        $response = $this->actingAs($coach)
            ->patch(route('enrollment-notes.update', $note), [
                'body' => '担当コーチが更新したメモ本文',
            ]);

        // Assert: リダイレクト・フラッシュ・DB 更新を検証する
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを更新しました。');
        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '担当コーチが更新したメモ本文',
        ]);
    }

    public function test_管理者がメモを更新できauthor_idが変更されない(): void
    {
        // Arrange: 作成者コーチ・管理者・受講登録・既存メモを作成
        $authorCoach = $this->createCoach();
        $admin = $this->createAdmin();
        $enrollment = $this->createEnrollment();
        $note = $this->createNote($enrollment, $authorCoach, '管理者更新前のメモ本文');

        // Act: 管理者がメモを更新する
        $response = $this->actingAs($admin)
            ->patch(route('enrollment-notes.update', $note), [
                'body' => '管理者が更新したメモ本文',
            ]);

        // Assert: リダイレクト・フラッシュ・本文更新・author_id 維持を検証する
        $note->refresh();
        $response->assertStatus(302);
        $response->assertRedirect(route('enrollments.show', $enrollment));
        $response->assertSessionHas('success', 'メモを更新しました。');
        $this->assertSame('管理者が更新したメモ本文', $note->body);
        $this->assertSame($authorCoach->id, $note->author_id);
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
