<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * QaThread モデルの主要リレーション・Cast を検証する Unit テスト。
 * 3 リレーション (certification / user / replies) + resolved_at datetime キャストを網羅する。
 */
class QaThreadTest extends TestCase
{
    use RefreshDatabase;

    private function createThread(array $overrides = []): QaThread
    {
        $certification = $overrides['certification'] ?? Certification::factory()->create();
        $user = $overrides['user'] ?? User::factory()->student()->create();
        unset($overrides['certification'], $overrides['user']);

        return QaThread::create(array_merge([
            'certification_id' => $certification->id,
            'user_id' => $user->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ], $overrides));
    }

    public function test_紐づく_certificationリレーションが正しく取得できる(): void
    {
        // Arrange
        $certification = Certification::factory()->create();
        $thread = $this->createThread(['certification' => $certification]);

        // Act
        $related = $thread->certification;

        // Assert
        $this->assertNotNull($related);
        $this->assertTrue($related->is($certification));
    }

    public function test_紐づく投稿者_userリレーションが正しく取得できる(): void
    {
        // Arrange
        $user = User::factory()->student()->create();
        $thread = $this->createThread(['user' => $user]);

        // Act
        $author = $thread->user;

        // Assert
        $this->assertNotNull($author);
        $this->assertTrue($author->is($user));
    }

    public function test_紐づく_repliesリレーションが正しく取得できる(): void
    {
        // Arrange
        $thread = $this->createThread();
        $otherThread = $this->createThread();
        $replier = User::factory()->student()->create();

        $ownReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $replier->id,
            'body' => '対象スレッドへの回答',
        ]);
        QaReply::create([
            'qa_thread_id' => $otherThread->id,
            'user_id' => $replier->id,
            'body' => '別スレッドへの回答',
        ]);

        // Act
        $replies = $thread->replies;

        // Assert
        $this->assertCount(1, $replies);
        $this->assertTrue($replies->first()->is($ownReply));
    }

    public function test_resolved_atが_datetime_carbonにキャストされる(): void
    {
        // Arrange
        $thread = $this->createThread([
            'status' => QaThreadStatus::Resolved,
            'resolved_at' => '2026-12-06 12:30:00',
        ]);

        // Act
        $fresh = $thread->fresh();

        // Assert
        $this->assertInstanceOf(Carbon::class, $fresh->resolved_at);
        $this->assertSame('2026-12-06 12:30:00', $fresh->resolved_at->format('Y-m-d H:i:s'));
    }
}
