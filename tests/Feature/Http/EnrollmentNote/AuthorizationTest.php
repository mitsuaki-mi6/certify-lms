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
 * 受講生メモ（enrollment_notes）の認証・認可テスト。
 *
 * 未認証リダイレクト、受講生・担当外コーチの 403 制御、
 * 論理削除済み Enrollment における UI 非表示・操作拒否を検証する。
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証で受講登録詳細画面へアクセスするとloginへリダイレクト(): void
    {
        // Arrange: 受講登録データを作成
        $enrollment = $this->createEnrollment();

        // Act: 未認証状態で受講登録詳細画面へアクセス
        $response = $this->get(route('enrollments.show', $enrollment));

        // Assert: ログイン画面へリダイレクトされること
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_未認証でメモ追加・編集画面表示・更新・削除を実行するとloginへリダイレクト(): void
    {
        // Arrange: 受講登録と既存メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $note = $this->createNote($enrollment, $coach, '元のメモ本文');

        // Act: 未認証状態でメモ追加・編集画面表示・更新・削除を実行
        $storeResponse = $this->post(route('enrollments.notes.store', $enrollment), [
            'body' => '未認証の追加メモ',
        ]);
        $editResponse = $this->get(route('enrollment-notes.edit', $note));
        $updateResponse = $this->patch(route('enrollment-notes.update', $note), [
            'body' => '未認証の更新メモ',
        ]);
        $destroyResponse = $this->delete(route('enrollment-notes.destroy', $note));

        // Assert: すべてログイン画面へリダイレクトされ、DBが変更されないこと
        $storeResponse->assertStatus(302);
        $storeResponse->assertRedirect('/login');
        $editResponse->assertStatus(302);
        $editResponse->assertRedirect('/login');
        $updateResponse->assertStatus(302);
        $updateResponse->assertRedirect('/login');
        $destroyResponse->assertStatus(302);
        $destroyResponse->assertRedirect('/login');

        $this->assertDatabaseMissing('enrollment_notes', ['body' => '未認証の追加メモ']);
        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'body' => '元のメモ本文',
        ]);
    }

    public function test_受講生で詳細画面を開くとメモ関係は表示されない(): void
    {
        // Arrange: 受講生本人と紐づく受講登録・メモを作成
        $student = $this->createStudent();
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment($student);
        $note = $this->createNote($enrollment, $coach, 'コーチメモ本文');

        // Act: 受講生で詳細画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('enrollments.show', $enrollment));

        // Assert: メモ追加フォーム・編集リンク・削除フォームが表示されないこと
        $response->assertOk();
        $response->assertDontSee('新規メモ');
        $response->assertDontSee(route('enrollments.notes.store', $enrollment), false);
        $response->assertDontSee(route('enrollment-notes.edit', $note), false);
        $response->assertDontSee(route('enrollment-notes.destroy', $note), false);
    }

    public function test_受講生でメモ追加・編集画面表示・更新・削除を実行すると403(): void
    {
        // Arrange: 受講生・コーチ・受講登録・メモを作成
        $student = $this->createStudent();
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment($student);
        $note = $this->createNote($enrollment, $coach, '変更されないメモ');

        // Act: 受講生でメモ追加・編集画面表示・更新・削除を実行
        $storeResponse = $this->actingAs($student)
            ->post(route('enrollments.notes.store', $enrollment), [
                'body' => '受講生による追加',
            ]);
        $editResponse = $this->actingAs($student)
            ->get(route('enrollment-notes.edit', $note));
        $updateResponse = $this->actingAs($student)
            ->patch(route('enrollment-notes.update', $note), [
                'body' => '受講生による更新',
            ]);
        $destroyResponse = $this->actingAs($student)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: すべて 403 となり、DB が変更されないこと
        $storeResponse->assertStatus(403);
        $editResponse->assertStatus(403);
        $updateResponse->assertStatus(403);
        $destroyResponse->assertStatus(403);

        $this->assertDatabaseMissing('enrollment_notes', ['body' => '受講生による追加']);
        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'body' => '変更されないメモ',
        ]);
    }

    public function test_担当外コーチで追加・編集画面・更新・削除へアクセスすると403(): void
    {
        // Arrange: 担当コーチ・担当外コーチ・受講登録・メモを作成
        $assignedCoach = $this->createCoach();
        $otherCoach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $assignedCoach->id);
        $note = $this->createNote($enrollment, $assignedCoach, '担当コーチのメモ');

        // Act: 担当外コーチで追加・編集画面表示・更新・削除を実行
        $storeResponse = $this->actingAs($otherCoach)
            ->post(route('enrollments.notes.store', $enrollment), [
                'body' => '担当外コーチの追加',
            ]);
        $editResponse = $this->actingAs($otherCoach)
            ->get(route('enrollment-notes.edit', $note));
        $updateResponse = $this->actingAs($otherCoach)
            ->patch(route('enrollment-notes.update', $note), [
                'body' => '担当外コーチの更新',
            ]);
        $destroyResponse = $this->actingAs($otherCoach)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: すべて 403 となり、DB が変更されないこと
        $storeResponse->assertStatus(403);
        $editResponse->assertStatus(403);
        $updateResponse->assertStatus(403);
        $destroyResponse->assertStatus(403);

        $this->assertDatabaseMissing('enrollment_notes', ['body' => '担当外コーチの追加']);
        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'body' => '担当コーチのメモ',
        ]);
    }

    public function test_論理削除済み_enrollmentの詳細画面でメモ関係は表示されない(): void
    {
        // Arrange: 担当コーチと論理削除済みの受講登録・メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '論理削除済み受講のメモ');
        $enrollment->delete();

        // Act: 担当コーチで論理削除済み受講登録の詳細画面へアクセス
        $response = $this->actingAs($coach)
            ->get(route('enrollments.show', $enrollment));

        // Assert: メモ追加フォーム・編集リンク・削除フォームが表示されないこと
        $response->assertOk();
        $response->assertDontSee('新規メモ');
        $response->assertDontSee(route('enrollments.notes.store', $enrollment), false);
        $response->assertDontSee(route('enrollment-notes.edit', $note), false);
        $response->assertDontSee(route('enrollment-notes.destroy', $note), false);
    }

    public function test_論理削除済み_enrollmentのメモの編集画面・更新・削除で403(): void
    {
        // Arrange: 担当コーチと論理削除済みの受講登録・メモを作成
        $coach = $this->createCoach();
        $enrollment = $this->createEnrollment();
        $this->assignCoach($enrollment->certification_id, $coach->id);
        $note = $this->createNote($enrollment, $coach, '削除不可メモ');
        $enrollment->delete();

        // Act: 担当コーチで編集画面表示・更新・削除を実行
        $editResponse = $this->actingAs($coach)
            ->get(route('enrollment-notes.edit', $note));
        $updateResponse = $this->actingAs($coach)
            ->patch(route('enrollment-notes.update', $note), [
                'body' => '更新試行',
            ]);
        $destroyResponse = $this->actingAs($coach)
            ->delete(route('enrollment-notes.destroy', $note));

        // Assert: すべて 403 となり、DB が変更されないこと
        $editResponse->assertStatus(403);
        $updateResponse->assertStatus(403);
        $destroyResponse->assertStatus(403);

        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'body' => '削除不可メモ',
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

    // 受講中ロールのコーチユーザーを作成する
    private function createCoach(): User
    {
        return User::factory()->create([
            'role' => UserRole::Coach,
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

        $cases = EnrollmentStatus::cases();
        $status = $cases[0] ?? 'active';

        return Enrollment::create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => $status,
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
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certificationId,
            'user_id' => $coachId,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
        ]);
    }
}
