<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 質問回答の投稿・編集・削除(/qa-board/{thread}/replies/*)の検証。
 * 認証・認可、受講生・担当コーチの投稿可否、回答投稿者本人の編集・物理削除制御を確認する。
 */
class CrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが回答投稿を実行するとログイン画面へリダイレクトされる(): void
    {
        // Arrange: 公開中資格、投稿者、対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '回答投稿テストスレッド',
            'body' => '回答投稿テスト本文',
        ]);

        // Act: 未認証状態で回答投稿を実行
        $response = $this->post(route('qa-board.replies.store', $thread), [
            'body' => '未認証ユーザーの回答',
        ]);

        // Assert: ログイン画面へリダイレクトされ、DBに保存されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $this->assertDatabaseMissing('qa_replies', ['body' => '未認証ユーザーの回答']);
    }

    public function test_未認証ユーザーが回答編集画面・更新を実行するとログイン画面へリダイレクトされる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、既存回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '回答編集テストスレッド',
            'body' => '回答編集テスト本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '編集前の回答本文',
        ]);

        // Act: 未認証状態で回答編集画面および更新を実行
        $editResponse = $this->get(route('qa-board.replies.edit', [$thread, $reply]));
        $updateResponse = $this->patch(route('qa-board.replies.update', [$thread, $reply]), [
            'body' => '更新後の回答本文',
        ]);

        // Assert: どちらもログイン画面へリダイレクトされ、DBが更新されないこと
        $editResponse->assertStatus(302);
        $editResponse->assertRedirect(route('login'));
        $updateResponse->assertStatus(302);
        $updateResponse->assertRedirect(route('login'));
        $this->assertDatabaseHas('qa_replies', [
            'id' => $reply->id,
            'body' => '編集前の回答本文',
        ]);
    }

    public function test_未認証ユーザーが回答削除を実行するとログイン画面へリダイレクトされる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、既存回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '回答削除テストスレッド',
            'body' => '回答削除テスト本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '削除対象の回答本文',
        ]);

        // Act: 未認証状態で回答削除を実行
        $response = $this->delete(route('qa-board.replies.destroy', [$thread, $reply]));

        // Assert: ログイン画面へリダイレクトされ、回答が削除されないこと
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id]);
    }

    public function test_受講中の受講生が回答を新規投稿できる(): void
    {
        // Arrange: 公開中資格、受講生、対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '受講生回答スレッド',
            'body' => '受講生回答本文',
        ]);

        // Act: 受講中の受講生で回答を新規投稿
        $response = $this->actingAs($student)
            ->post(route('qa-board.replies.store', $thread), [
                'body' => '受講生からの回答コメントです',
            ]);

        // Assert: リダイレクトされ、回答レコードが保存されること
        $response->assertStatus(302);
        $this->assertDatabaseHas('qa_replies', [
            'qa_thread_id' => $thread->id,
            'user_id' => $student->id,
            'body' => '受講生からの回答コメントです',
        ]);
    }

    public function test_担当コーチが回答を新規投稿できる(): void
    {
        // Arrange: 公開中資格、受講生、管理者、担当コーチ、対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '担当コーチ回答スレッド',
            'body' => '担当コーチ回答本文',
        ]);

        // Act: 担当コーチで回答を新規投稿
        $response = $this->actingAs($coach)
            ->post(route('qa-board.replies.store', $thread), [
                'body' => '担当コーチからの回答コメントです',
            ]);

        // Assert: リダイレクトされ、回答レコードが保存されること
        $response->assertStatus(302);
        $this->assertDatabaseHas('qa_replies', [
            'qa_thread_id' => $thread->id,
            'user_id' => $coach->id,
            'body' => '担当コーチからの回答コメントです',
        ]);
    }

    public function test_担当外コーチ・非受講中ユーザー・管理者は回答を新規投稿できない（403）(): void
    {
        // Arrange: 公開中資格、受講生、担当外コーチ、退会ユーザー、管理者、対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $unassignedCoach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '投稿不可対象スレッド',
            'body' => '投稿不可対象本文',
        ]);

        // Act: 各対象外ユーザーで回答投稿を実行
        $coachResponse = $this->actingAs($unassignedCoach)
            ->post(route('qa-board.replies.store', $thread), [
                'body' => '担当外コーチの回答',
            ]);
        $withdrawnResponse = $this->actingAs($withdrawnUser)
            ->post(route('qa-board.replies.store', $thread), [
                'body' => '非受講中ユーザーの回答',
            ]);
        $adminResponse = $this->actingAs($admin)
            ->post(route('qa-board.replies.store', $thread), [
                'body' => '管理者の回答',
            ]);

        // Assert: すべて403になり、DBに保存されないこと
        $coachResponse->assertStatus(403);
        $withdrawnResponse->assertStatus(403);
        $adminResponse->assertStatus(403);
        $this->assertDatabaseMissing('qa_replies', ['qa_thread_id' => $thread->id]);
    }

    public function test_回答投稿者本人が回答編集画面を表示できる(): void
    {
        // Arrange: 公開中資格、回答投稿者本人、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $replyAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $replyAuthor->id,
            'title' => '回答編集画面スレッド',
            'body' => '回答編集画面本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replyAuthor->id,
            'body' => '編集画面に表示される回答',
        ]);

        // Act: 回答投稿者本人で編集画面へアクセス
        $response = $this->actingAs($replyAuthor)
            ->get(route('qa-board.replies.edit', [$thread, $reply]));

        // Assert: 200 OKが返り、既存の回答本文が表示されること
        $response->assertOk();
        $response->assertSee('編集画面に表示される回答');
    }

    public function test_回答投稿者本人が回答本文を更新できる(): void
    {
        // Arrange: 公開中資格、回答投稿者本人、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $replyAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $replyAuthor->id,
            'title' => '回答更新スレッド',
            'body' => '回答更新本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replyAuthor->id,
            'body' => '更新前の回答',
        ]);

        // Act: 回答投稿者本人で回答本文を更新
        $response = $this->actingAs($replyAuthor)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), [
                'body' => '更新後の回答',
            ]);

        // Assert: リダイレクトされ、DBの回答本文が更新されること
        $reply->refresh();
        $response->assertStatus(302);
        $this->assertSame('更新後の回答', $reply->body);
    }

    public function test_回答投稿者以外のユーザーや管理者が回答編集・更新を実行すると403になる(): void
    {
        // Arrange: 公開中資格、回答投稿者、別受講生、管理者、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $replyAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $replyAuthor->id,
            'title' => '他人の回答編集不可スレッド',
            'body' => '他人の回答編集不可本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replyAuthor->id,
            'body' => '変更されない回答',
        ]);

        // Act: 別受講生および管理者で更新を実行
        $otherStudentResponse = $this->actingAs($otherStudent)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), [
                'body' => '別受講生による不正更新',
            ]);
        $adminResponse = $this->actingAs($admin)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), [
                'body' => '管理者による不正更新',
            ]);

        // Assert: どちらも403になり、DBの回答が変更されないこと
        $reply->refresh();
        $otherStudentResponse->assertStatus(403);
        $adminResponse->assertStatus(403);
        $this->assertSame('変更されない回答', $reply->body);
    }

    public function test_回答投稿者本人が回答を物理削除できる(): void
    {
        // Arrange: 公開中資格、回答投稿者本人、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $replyAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $replyAuthor->id,
            'title' => '回答削除スレッド',
            'body' => '回答削除本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replyAuthor->id,
            'body' => '削除される回答',
        ]);

        // Act: 回答投稿者本人で回答を削除
        $response = $this->actingAs($replyAuthor)
            ->delete(route('qa-board.replies.destroy', [$thread, $reply]));

        // Assert: リダイレクトされ、DBから物理削除されること
        $response->assertStatus(302);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply->id]);
    }

    public function test_回答投稿者以外のユーザーや管理者は回答を削除できない（403）(): void
    {
        // Arrange: 公開中資格、回答投稿者、別受講生、管理者、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $replyAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $replyAuthor->id,
            'title' => '他人の回答削除不可スレッド',
            'body' => '他人の回答削除不可本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replyAuthor->id,
            'body' => '削除されない回答',
        ]);

        // Act: 別受講生および管理者で削除を実行
        $otherStudentResponse = $this->actingAs($otherStudent)
            ->delete(route('qa-board.replies.destroy', [$thread, $reply]));
        $adminResponse = $this->actingAs($admin)
            ->delete(route('qa-board.replies.destroy', [$thread, $reply]));

        // Assert: どちらも403になり、DBから削除されないこと
        $otherStudentResponse->assertStatus(403);
        $adminResponse->assertStatus(403);
        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id]);
    }
}
