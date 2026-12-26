<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 個別既読化・遷移（POST /notifications/{notification}/read）と通知詳細（GET /notifications/{notification}）を検証する Feature テスト。
 */
class ReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_未読通知の個別既読化でread_atが更新される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => 'チャット通知',
            'body' => '新着メッセージがあります。',
            'notification_type' => 'chat_message_received',
            'url' => '/chat-rooms/1',
        ]);

        // Act
        $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_未読通知の個別既読化でフラッシュメッセージが付与されない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => 'チャット通知',
            'body' => '新着メッセージがあります。',
            'notification_type' => 'chat_message_received',
            'url' => '/chat-rooms/1',
        ]);

        // Act
        $response = $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertSessionMissing('success');
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('status');
    }

    public function test_data_urlありの未読通知は個別既読化後に業務画面へリダイレクトされる(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $targetUrl = '/chat-rooms/1';
        $notification = $this->createNotificationFor($user, [
            'title' => 'チャット通知',
            'body' => '新着メッセージがあります。',
            'notification_type' => 'chat_message_received',
            'url' => $targetUrl,
        ]);

        // Act
        $response = $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect($targetUrl);
    }

    public function test_data_urlなしの未読通知は個別既読化後に詳細画面へリダイレクトされる(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => '運営からのお知らせ',
            'body' => 'メンテナンスのお知らせです。',
            'notification_type' => 'admin_announcement',
        ]);

        // Act
        $response = $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect(route('notifications.show', $notification));
    }

    public function test_既読済み通知の個別既読化では元のread_atが上書きされない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $originalReadAt = Carbon::parse('2026-12-20 09:30:00');
        $notification = $this->createNotificationFor(
            $user,
            [
                'title' => '既読通知',
                'body' => 'すでに読んだ通知です。',
                'notification_type' => 'chat_message_received',
                'url' => '/chat-rooms/1',
            ],
            $originalReadAt
        );

        // Act
        $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $this->assertTrue($originalReadAt->equalTo($notification->fresh()->read_at));
    }

    public function test_既読済み通知の個別既読化でも指定先へリダイレクトされる(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $targetUrl = '/qa-board/1';
        $notification = $this->createNotificationFor(
            $user,
            [
                'title' => '既読通知',
                'body' => 'すでに読んだ通知です。',
                'notification_type' => 'qa_reply_received',
                'url' => $targetUrl,
            ],
            Carbon::parse('2026-12-20 09:30:00')
        );

        // Act
        $response = $this->actingAs($user)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect($targetUrl);
    }

    public function test_通知詳細画面でタイトルと本文が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => '重要なお知らせ',
            'body' => '詳細本文のテストです。',
            'notification_type' => 'chat_message_received',
        ]);

        // Act
        $response = $this->actingAs($user)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
        $response->assertSee('重要なお知らせ');
        $response->assertSee('詳細本文のテストです。');
    }

    public function test_通知詳細画面で受信日時が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $createdAt = Carbon::parse('2026-12-25 14:35:00');
        $notification = $this->createNotificationFor(
            $user,
            [
                'title' => '日時確認通知',
                'body' => '受信日時のテストです。',
                'notification_type' => 'chat_message_received',
            ],
            null,
            $createdAt
        );

        // Act
        $response = $this->actingAs($user)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
        $response->assertSee('2026/12/25 14:35');
    }

    public function test_通知詳細画面で運営お知らせラベルが表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => 'メンテナンス連絡',
            'body' => 'システムメンテナンスを実施します。',
            'notification_type' => 'admin_announcement',
        ]);

        // Act
        $response = $this->actingAs($user)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
        $response->assertSee('運営からのお知らせ');
    }

    public function test_通知詳細画面で通知一覧へ戻る導線が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($user, [
            'title' => '導線確認通知',
            'body' => '一覧に戻るリンクの確認です。',
            'notification_type' => 'chat_message_received',
        ]);

        // Act
        $response = $this->actingAs($user)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
        $response->assertSee('通知一覧に戻る');
        $response->assertSee(route('notifications.index'), false);
    }

    public function test_通知詳細画面で本文の改行と_xs_sエスケープが維持される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $rawBody = "1行目の本文\n<script>alert('xss')</script>";
        $notification = $this->createNotificationFor($user, [
            'title' => '安全性確認通知',
            'body' => $rawBody,
            'notification_type' => 'admin_announcement',
        ]);

        // Act
        $response = $this->actingAs($user)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
        $response->assertSee('whitespace-pre-wrap', false);
        $response->assertDontSee("<script>alert('xss')</script>", false);
        $response->assertSee('&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;', false);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createNotificationFor(
        User $user,
        array $data,
        ?Carbon $readAt = null,
        ?Carbon $createdAt = null
    ): DatabaseNotification {
        $timestamp = $createdAt ?? now();

        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => $data,
            'read_at' => $readAt,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
