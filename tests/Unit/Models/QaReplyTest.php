<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QaReply モデルの主要リレーション・ULID 主キーを検証する Unit テスト。
 * 2 リレーション (thread / user) + 新規作成時の ULID 主キー付与・取得を網羅する。
 */
class QaReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_紐づく親スレッド_qa_threadが正しく取得できる(): void
    {
        // Arrange
        $certification = Certification::factory()->create();
        $user = User::factory()->student()->create();
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $user->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);
        $otherThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $user->id,
            'title' => '別質問タイトル',
            'body' => '別質問本文',
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);

        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $user->id,
            'body' => '対象スレッドへの回答',
        ]);
        QaReply::create([
            'qa_thread_id' => $otherThread->id,
            'user_id' => $user->id,
            'body' => '別スレッドへの回答',
        ]);

        // Act
        $parentThread = $reply->qaThread;

        // Assert
        $this->assertNotNull($parentThread);
        $this->assertTrue($parentThread->is($thread));
    }

    public function test_紐づく投稿者_userが正しく取得できる(): void
    {
        // Arrange
        $certification = Certification::factory()->create();
        $authorUser = User::factory()->student()->create();
        $replierUser = User::factory()->student()->create();
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $authorUser->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);

        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replierUser->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        $author = $reply->user;

        // Assert
        $this->assertNotNull($author);
        $this->assertTrue($author->is($replierUser));
    }

    public function test_新規作成時に_uli_d主キーが正しく付与取得できる(): void
    {
        // Arrange
        $certification = Certification::factory()->create();
        $user = User::factory()->student()->create();
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $user->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);

        $reply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $user->id,
            'body' => 'テスト回答本文',
        ]);

        // Act
        $fresh = $reply->fresh();

        // Assert
        $this->assertNotNull($fresh);
        $this->assertNotEmpty($fresh->id);
        $this->assertTrue(Str::isUlid($fresh->id));
        $this->assertSame($reply->id, $fresh->id);
    }
}
