<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\QaReply;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReplyReceivedNotification;
use App\UseCases\QaReply\AdminDestroyReplyAction;
use App\UseCases\QaReply\DestroyAction;
use App\UseCases\QaReply\StoreAction;
use App\UseCases\QaReply\UpdateAction;
use Illuminate\Foundation\Testing\RefreshDatabase; // 20261226 追加 MN
use Illuminate\Support\Facades\Mail; // 20261226 追加 MN
use Illuminate\Support\Facades\Notification; // 20261226 追加 MN
use Tests\TestCase;

/**
 * QaReply 作成・更新・削除 Action の検証。
 * 回答の登録、更新、削除、管理者による削除がDBへ正しく反映されることを確認する。
 */
class ReplyActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_スレッドに紐づく回答を_d_bへ登録できる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッドを作成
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
            'title' => '回答登録テストスレッド',
            'body' => '回答登録テスト本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // Act: 回答登録処理を実行
        $reply = (app(StoreAction::class))($thread, $author, [
            'body' => '新規登録された回答本文',
        ]);

        // Assert: スレッドに紐づく回答がDBへ登録されること
        $this->assertSame($thread->id, $reply->qa_thread_id);
        $this->assertSame($author->id, $reply->user_id);
        $this->assertSame('新規登録された回答本文', $reply->body);
        $this->assertDatabaseHas('qa_replies', [
            'id' => $reply->id,
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '新規登録された回答本文',
        ]);
    }

    public function test_既存の回答本文を_d_b上で更新できる(): void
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
            'title' => '回答更新テストスレッド',
            'body' => '回答更新テスト本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '更新前の回答本文',
        ]);

        // Act: 回答更新処理を実行
        $updated = (app(UpdateAction::class))($reply, [
            'body' => '更新後の回答本文',
        ]);

        // Assert: 回答本文がDB上で更新されること
        $this->assertSame('更新後の回答本文', $updated->body);
        $this->assertDatabaseHas('qa_replies', [
            'id' => $reply->id,
            'body' => '更新後の回答本文',
        ]);
    }

    public function test_指定された回答を_d_bから物理削除できる(): void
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
            'title' => '回答削除テストスレッド',
            'body' => '回答削除テスト本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '削除対象の回答本文',
        ]);

        // Act: 回答削除処理を実行
        (app(DestroyAction::class))($reply);

        // Assert: 回答がDBから物理削除されること
        $this->assertDatabaseMissing('qa_replies', [
            'id' => $reply->id,
        ]);
    }

    public function test_管理者が任意の回答を_d_bから物理削除できる(): void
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
            'title' => '管理者回答削除テストスレッド',
            'body' => '管理者回答削除テスト本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '管理者が削除する回答本文',
        ]);

        // Act: 管理者向け回答削除処理を実行
        (app(AdminDestroyReplyAction::class))($reply);

        // Assert: 回答がDBから物理削除されること
        $this->assertDatabaseMissing('qa_replies', [
            'id' => $reply->id,
        ]);
    }

    public function test_他者への回答時に当事者へ_q_a回答通知とメールが発火する(): void // 20261226 追加 MN
    {
        // Arrange: 通知・メール Fake と投稿者・既存回答者・スレッドを作成
        Notification::fake();
        Mail::fake();

        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $previousReplier = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $newReplier = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '通知検証スレッド',
            'body' => '通知検証本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $previousReplier->id,
            'body' => '既存の回答',
        ]);

        // Act: 別コーチが回答を投稿
        (app(StoreAction::class))($thread, $newReplier, [
            'body' => '新しい回答',
        ]);

        // Assert: 投稿者と既存回答者のみに database/mail 通知され、回答者本人には送られないことを確認
        foreach ([$author, $previousReplier] as $recipient) {
            Notification::assertSentTo(
                $recipient,
                QaReplyReceivedNotification::class,
                function (QaReplyReceivedNotification $notification, array $channels) use ($recipient): bool {
                    $data = $notification->toArray($recipient);

                    return $channels === ['database', 'mail']
                        && ($data['notification_type'] ?? null) === 'qa_reply_received';
                }
            );
        }
        Notification::assertNotSentTo($newReplier, QaReplyReceivedNotification::class);
    }

    public function test_自己回答時は通知とメールが発火しない(): void // 20261226 追加 MN
    {
        // Arrange: 通知・メール Fake と投稿者・スレッドを作成
        Notification::fake();
        Mail::fake();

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
            'title' => '通知検証スレッド',
            'body' => '通知検証本文',
            'status' => QaThreadStatus::Unresolved,
        ]);

        // Act: 投稿者自身が回答を投稿
        (app(StoreAction::class))($thread, $author, [
            'body' => '自己補足コメント',
        ]);

        // Assert: 自己回答時は通知されないことを確認
        Notification::assertNotSentTo($author, QaReplyReceivedNotification::class);
    }

    public function test_退会済みとadmin当事者には通知とメールが発火しない(): void // 20261226 追加 MN
    {
        // Arrange: 除外対象（退会済み・admin）と適格な既存回答者を含むスレッドを作成
        Notification::fake();
        Mail::fake();

        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $withdrawnAuthor = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        $adminReplier = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $eligibleReplier = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $replier = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $withdrawnAuthor->id,
            'title' => '通知検証スレッド',
            'body' => '通知検証本文',
            'status' => QaThreadStatus::Unresolved,
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $adminReplier->id,
            'body' => '管理者回答',
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $eligibleReplier->id,
            'body' => '適格コーチ回答',
        ]);

        // Act: 新しい回答を投稿
        (app(StoreAction::class))($thread, $replier, [
            'body' => '除外確認用回答',
        ]);

        // Assert: 退会済み・admin・回答者本人には通知されず、適格な既存回答者には通知されることを確認
        Notification::assertNotSentTo($withdrawnAuthor, QaReplyReceivedNotification::class);
        Notification::assertNotSentTo($adminReplier, QaReplyReceivedNotification::class);
        Notification::assertNotSentTo($replier, QaReplyReceivedNotification::class);
        Notification::assertSentTo($eligibleReplier, QaReplyReceivedNotification::class);
    }
}
