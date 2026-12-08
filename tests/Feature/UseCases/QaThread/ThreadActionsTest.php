<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\QaThread;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\UseCases\QaThread\AdminDestroyThreadAction;
use App\UseCases\QaThread\AdminIndexAction;
use App\UseCases\QaThread\AdminShowAction;
use App\UseCases\QaThread\DestroyAction;
use App\UseCases\QaThread\IndexAction;
use App\UseCases\QaThread\ResolveAction;
use App\UseCases\QaThread\ShowAction;
use App\UseCases\QaThread\StoreAction;
use App\UseCases\QaThread\UnresolveAction;
use App\UseCases\QaThread\UpdateAction;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QaThread Action 全般の検証。
 * 一般向け・管理者向けの取得、作成、更新、削除、解決状態切替を確認する。
 */
class ThreadActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_一覧取得処理が公開中資格のスレッドを新着順で取得できる(): void
    {
        // Arrange: 公開中資格、非公開資格、受講生、スレッドを作成
        $publishedCert = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $draftCert = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        $olderThread = QaThread::create([
            'certification_id' => $publishedCert->id,
            'user_id' => $student->id,
            'title' => '古い公開中スレッド',
            'body' => '古い本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        $newerThread = QaThread::create([
            'certification_id' => $publishedCert->id,
            'user_id' => $student->id,
            'title' => '新しい公開中スレッド',
            'body' => '新しい本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaThread::create([
            'certification_id' => $draftCert->id,
            'user_id' => $student->id,
            'title' => '非公開資格スレッド',
            'body' => '非公開本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // 作成順と作成日時の前後関係を確実に分けるため created_at を更新
        $olderThread->forceFill(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()])->save();
        $newerThread->forceFill(['created_at' => now()->addMinute(), 'updated_at' => now()->addMinute()])->save();

        // Act: 一覧取得処理を実行
        $result = (app(IndexAction::class))($student);
        $titles = $result['threads']->getCollection()->pluck('title')->all();

        // Assert: 公開中資格のスレッドのみ新着順で取得されること
        $this->assertSame([$newerThread->title, $olderThread->title], $titles);
    }

    public function test_一覧取得処理で資格・解決ステータス・キーワードによる絞り込みができる(): void
    {
        // Arrange: 2つの公開中資格、受講生、条件の異なるスレッドを作成
        $certA = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $certB = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        $targetThread = QaThread::create([
            'certification_id' => $certA->id,
            'user_id' => $student->id,
            'title' => 'Laravelのルーティング質問',
            'body' => 'ルート名が解決できません',
            'status' => QaThreadStatus::Resolved,
        ]);
        QaThread::create([
            'certification_id' => $certA->id,
            'user_id' => $student->id,
            'title' => 'Laravelのルーティング質問',
            'body' => '未解決の別スレッド',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaThread::create([
            'certification_id' => $certB->id,
            'user_id' => $student->id,
            'title' => 'Laravelのルーティング質問',
            'body' => '別資格の解決済みスレッド',
            'status' => QaThreadStatus::Resolved,
        ]);

        // Act: 資格ID・解決ステータス・キーワードで絞り込み
        $result = (app(IndexAction::class))($student, [
            'certification_id' => $certA->id,
            'status' => QaThreadStatus::Resolved->value,
            'keyword' => 'ルート名',
        ]);
        $ids = $result['threads']->getCollection()->pluck('id')->all();

        // Assert: 条件に合致するスレッドのみ取得されること
        $this->assertSame([$targetThread->id], $ids);
    }

    public function test_詳細取得処理でスレッドと紐づく回答一覧古い順が取得できる(): void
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
            'title' => '詳細取得スレッド',
            'body' => '詳細取得本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        $firstReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '最初の回答',
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);
        $secondReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '次の回答',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Act: 詳細取得処理を実行
        $result = (app(ShowAction::class))($thread);
        $fetchedThread = $result['thread'];
        $replyBodies = $fetchedThread->replies->pluck('body')->all();

        // Assert: スレッドと古い順の回答一覧が取得されること
        $this->assertSame($thread->id, $fetchedThread->id);
        $this->assertSame([$firstReply->body, $secondReply->body], $replyBodies);
    }

    public function test_新規作成処理で未解決状態かつ解決日時なしでスレッドを_d_bへ登録できる(): void
    {
        // Arrange: 公開中資格と受講生を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 新規作成処理を実行
        $created = (app(StoreAction::class))($student, [
            'certification_id' => $certification->id,
            'title' => '新規作成タイトル',
            'body' => '新規作成本文',
        ]);

        // Assert: 未解決状態で作成され、resolved_at が null であること
        $this->assertSame($certification->id, $created->certification_id);
        $this->assertSame($student->id, $created->user_id);
        $this->assertSame('新規作成タイトル', $created->title);
        $this->assertSame('新規作成本文', $created->body);
        $this->assertSame(QaThreadStatus::Unresolved, $created->status);
        $this->assertNull($created->resolved_at);
        $this->assertDatabaseHas('qa_threads', [
            'id' => $created->id,
            'title' => '新規作成タイトル',
            'status' => QaThreadStatus::Unresolved->value,
        ]);
    }

    public function test_更新処理でスレッドのタイトルと本文を_d_b上で更新できる(): void
    {
        // Arrange: 公開中資格、投稿者、既存スレッドを作成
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
            'title' => '更新前タイトル',
            'body' => '更新前本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // Act: 更新処理を実行
        $updated = (app(UpdateAction::class))($thread, [
            'title' => '更新後タイトル',
            'body' => '更新後本文',
        ]);

        // Assert: タイトルと本文が更新されること
        $this->assertSame('更新後タイトル', $updated->title);
        $this->assertSame('更新後本文', $updated->body);
        $this->assertDatabaseHas('qa_threads', [
            'id' => $thread->id,
            'title' => '更新後タイトル',
            'body' => '更新後本文',
        ]);
    }

    public function test_回答があるスレッドを削除しようとするとエラーになり_d_bから削除されない(): void
    {
        // Arrange: 公開中資格、投稿者、回答付きスレッドを作成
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
            'title' => '回答ありスレッド',
            'body' => '回答あり本文',
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '削除を妨げる回答',
        ]);

        // Act & Assert: 削除処理を実行するとエラーが発生し、スレッドが残ること
        $this->expectException(DomainException::class);

        try {
            (app(DestroyAction::class))($thread);
        } finally {
            $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
        }
    }

    public function test_回答が0件のスレッドを_d_bから物理削除できる(): void
    {
        // Arrange: 公開中資格、投稿者、回答0件のスレッドを作成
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
            'title' => '回答0件スレッド',
            'body' => '回答0件本文',
        ]);

        // Act: 削除処理を実行
        (app(DestroyAction::class))($thread);

        // Assert: スレッドがDBから削除されること
        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
    }

    public function test_スレッドを解決済みにすると解決状態になり解決日時が_d_bに記録される(): void
    {
        // Arrange: 公開中資格、投稿者、未解決スレッドを作成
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
            'title' => '解決処理スレッド',
            'body' => '解決処理本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // Act: 解決にする処理を実行
        $updated = (app(ResolveAction::class))($thread);
        $thread->refresh();

        // Assert: 解決状態になり、resolved_at が設定されること
        $this->assertSame(QaThreadStatus::Resolved, $thread->status);
        $this->assertNotNull($thread->resolved_at);
        $this->assertSame(QaThreadStatus::Resolved, $updated->status);
        $this->assertNotNull($updated->resolved_at);
    }

    public function test_解決済みスレッドを未解決に戻すと未解決状態になり解決日時が_d_bから消える(): void
    {
        // Arrange: 公開中資格、投稿者、解決済みスレッドを作成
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
            'title' => '未解決戻しスレッド',
            'body' => '未解決戻し本文',
            'status' => QaThreadStatus::Resolved,
            'resolved_at' => now(),
        ]);

        // Act: 未解決に戻す処理を実行
        $updated = (app(UnresolveAction::class))($thread);
        $thread->refresh();

        // Assert: 未解決状態になり、resolved_at が NULL になること
        $this->assertSame(QaThreadStatus::Unresolved, $thread->status);
        $this->assertNull($thread->resolved_at);
        $this->assertSame(QaThreadStatus::Unresolved, $updated->status);
        $this->assertNull($updated->resolved_at);
    }

    public function test_管理者一覧取得処理が公開停止中を含む全資格のスレッドを取得できる(): void
    {
        // Arrange: 公開中資格、非公開資格、受講生、各資格のスレッドを作成
        $publishedCert = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $draftCert = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        QaThread::create([
            'certification_id' => $publishedCert->id,
            'user_id' => $student->id,
            'title' => '管理者一覧_公開中スレッド',
            'body' => '本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaThread::create([
            'certification_id' => $draftCert->id,
            'user_id' => $student->id,
            'title' => '管理者一覧_非公開スレッド',
            'body' => '本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // Act: 管理者一覧取得処理を実行
        $result = (app(AdminIndexAction::class))([]);
        $titles = $result['threads']->getCollection()->pluck('title')->all();

        // Assert: 公開中・非公開どちらのスレッドも取得されること
        $this->assertContains('管理者一覧_公開中スレッド', $titles);
        $this->assertContains('管理者一覧_非公開スレッド', $titles);
    }

    public function test_管理者詳細取得処理で公開停止中資格のスレッドと回答一覧が取得できる(): void
    {
        // Arrange: 非公開資格、受講生、スレッド、回答を作成
        $draftCert = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $draftCert->id,
            'user_id' => $student->id,
            'title' => '管理者詳細_非公開スレッド',
            'body' => '管理者詳細本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $student->id,
            'body' => '管理者詳細の回答',
        ]);

        // Act: 管理者詳細取得処理を実行
        $result = (app(AdminShowAction::class))($thread);
        $fetchedThread = $result['thread'];

        // Assert: スレッドと紐づく回答が取得されること
        $this->assertSame($thread->id, $fetchedThread->id);
        $this->assertCount(1, $fetchedThread->replies);
        $this->assertSame('管理者詳細の回答', $fetchedThread->replies->first()->body);
    }

    public function test_管理者がスレッドを削除すると紐づく回答も_d_bからまとめて物理削除される(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、複数の紐づく回答を作成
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
            'title' => '管理者削除スレッド',
            'body' => '管理者削除本文',
        ]);
        $reply1 = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => 'まとめて削除される回答1',
        ]);
        $reply2 = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => 'まとめて削除される回答2',
        ]);

        // Act: 管理者向けスレッド削除処理を実行
        (app(AdminDestroyThreadAction::class))($thread);

        // Assert: スレッドと紐づく回答がすべてDBから削除されること
        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply1->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply2->id]);
    }
}
