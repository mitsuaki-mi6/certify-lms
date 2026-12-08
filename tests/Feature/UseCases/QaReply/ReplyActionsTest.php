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
use App\UseCases\QaReply\AdminDestroyReplyAction;
use App\UseCases\QaReply\DestroyAction;
use App\UseCases\QaReply\StoreAction;
use App\UseCases\QaReply\UpdateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
