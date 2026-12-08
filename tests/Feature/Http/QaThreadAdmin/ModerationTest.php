<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThreadAdmin;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者 質問掲示板一覧・詳細・削除(/admin/qa-board/*)の検証。
 * 認証・認可、公開停止中を含む全資格の横断閲覧・詳細閲覧、スレッド一括削除・任意回答削除を確認する。
 */
class ModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが管理者掲示板ルートにアクセスするとログイン画面へリダイレクトされる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、回答を作成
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
            'title' => '未認証アクセス対象スレッド',
            'body' => '未認証アクセス対象本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '未認証アクセス対象回答',
        ]);

        // Act: 未認証状態で管理者掲示板の各ルートへアクセス
        $indexResponse = $this->get(route('admin.qa-board.index'));
        $showResponse = $this->get(route('admin.qa-board.show', $thread));
        $destroyThreadResponse = $this->delete(route('admin.qa-board.destroy', $thread));
        $destroyReplyResponse = $this->delete(route('admin.qa-board.replies.destroy', [$thread, $reply]));

        // Assert: すべてログイン画面へリダイレクトされること
        $indexResponse->assertStatus(302);
        $indexResponse->assertRedirect(route('login'));
        $showResponse->assertStatus(302);
        $showResponse->assertRedirect(route('login'));
        $destroyThreadResponse->assertStatus(302);
        $destroyThreadResponse->assertRedirect(route('login'));
        $destroyReplyResponse->assertStatus(302);
        $destroyReplyResponse->assertRedirect(route('login'));
    }

    public function test_受講生・コーチが管理者掲示板一覧・詳細・削除にアクセスすると403になる(): void
    {
        // Arrange: 公開中資格、受講生、コーチ、スレッド、回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '認可テストスレッド',
            'body' => '認可テスト本文',
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $student->id,
            'body' => '認可テスト回答',
        ]);

        // Act & Assert: 受講生は一覧・詳細・削除すべて403になること
        $this->actingAs($student)->get(route('admin.qa-board.index'))->assertStatus(403);
        $this->actingAs($student)->get(route('admin.qa-board.show', $thread))->assertStatus(403);
        $this->actingAs($student)->delete(route('admin.qa-board.destroy', $thread))->assertStatus(403);
        $this->actingAs($student)->delete(route('admin.qa-board.replies.destroy', [$thread, $reply]))->assertStatus(403);

        // Act & Assert: コーチも一覧・詳細・削除すべて403になること
        $this->actingAs($coach)->get(route('admin.qa-board.index'))->assertStatus(403);
        $this->actingAs($coach)->get(route('admin.qa-board.show', $thread))->assertStatus(403);
        $this->actingAs($coach)->delete(route('admin.qa-board.destroy', $thread))->assertStatus(403);
        $this->actingAs($coach)->delete(route('admin.qa-board.replies.destroy', [$thread, $reply]))->assertStatus(403);
    }

    public function test_管理者が公開停止中を含む全資格のスレッド一覧を閲覧できる(): void
    {
        // Arrange: 公開中資格・公開停止中資格、投稿者、各資格のスレッドを作成
        $publishedCert = Certification::factory()->create([
            'name' => '公開中資格タイトル',
            'status' => CertificationStatus::Published,
        ]);
        $suspendedCert = Certification::factory()->create([
            'name' => '公開停止中資格タイトル',
            'status' => CertificationStatus::Draft,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        QaThread::create([
            'certification_id' => $publishedCert->id,
            'user_id' => $author->id,
            'title' => '公開中資格のスレッド',
            'body' => '公開中資格スレッド本文',
        ]);
        QaThread::create([
            'certification_id' => $suspendedCert->id,
            'user_id' => $author->id,
            'title' => '公開停止中資格のスレッド',
            'body' => '公開停止中資格スレッド本文',
        ]);

        // Act: 管理者で掲示板一覧へアクセス
        $response = $this->actingAs($admin)->get(route('admin.qa-board.index'));

        // Assert: 200 OKが返り、公開中・公開停止中どちらの資格のスレッドも閲覧できること
        $response->assertOk();
        $response->assertSee('公開中資格のスレッド');
        $response->assertSee('公開停止中資格のスレッド');
    }

    public function test_管理者が公開停止中を含む全資格のスレッド詳細を閲覧できる(): void
    {
        // Arrange: 公開停止中資格、投稿者、スレッド、複数回答を作成
        $suspendedCert = Certification::factory()->create([
            'name' => '公開停止中資格詳細',
            'status' => CertificationStatus::Draft,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $suspendedCert->id,
            'user_id' => $author->id,
            'title' => '公開停止中スレッド詳細タイトル',
            'body' => '公開停止中スレッド詳細本文',
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '詳細画面で確認する回答1',
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '詳細画面で確認する回答2',
        ]);

        // Act: 管理者で公開停止中資格のスレッド詳細へアクセス
        $response = $this->actingAs($admin)->get(route('admin.qa-board.show', $thread));

        // Assert: 200 OKが返り、スレッド内容と紐づく回答が表示されること
        $response->assertOk();
        $response->assertSee('公開停止中スレッド詳細タイトル');
        $response->assertSee('公開停止中スレッド詳細本文');
        $response->assertSee('詳細画面で確認する回答1');
        $response->assertSee('詳細画面で確認する回答2');
    }

    public function test_管理者がスレッドを物理削除すると紐づく回答も一括削除される(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、複数の紐づく回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '一括削除対象スレッド',
            'body' => '一括削除対象本文',
        ]);
        $reply1 = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '一括削除される回答1',
        ]);
        $reply2 = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '一括削除される回答2',
        ]);

        // Act: 管理者でスレッドを削除
        $response = $this->actingAs($admin)->delete(route('admin.qa-board.destroy', $thread));

        // Assert: リダイレクトされ、スレッドと紐づく回答がDBから物理削除されること
        $response->assertStatus(302);
        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply1->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply2->id]);
    }

    public function test_管理者が任意の回答を物理削除できる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、削除対象回答と残す回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '任意回答削除テストスレッド',
            'body' => '任意回答削除テスト本文',
        ]);
        $targetReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '管理者が削除する回答',
        ]);
        $keepReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '残っている回答',
        ]);

        // Act: 管理者で任意の回答を削除
        $response = $this->actingAs($admin)->delete(route('admin.qa-board.replies.destroy', [$thread, $targetReply]));

        // Assert: リダイレクトされ、指定の回答のみ物理削除されスレッドと他回答は残ること
        $response->assertStatus(302);
        $this->assertDatabaseMissing('qa_replies', ['id' => $targetReply->id]);
        $this->assertDatabaseHas('qa_replies', ['id' => $keepReply->id]);
        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }
}
