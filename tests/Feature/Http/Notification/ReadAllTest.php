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
 * 全件既読化（POST /notifications/read-all）を検証する Feature テスト。
 */
class ReadAllTest extends TestCase
{
    use RefreshDatabase;

    public function test_ログインユーザー本人の未読通知がすべて既読化される(): void
    {
        // Arrange: 受講生と未読通知2件を用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $unread1 = $this->createNotificationFor($user, '未読1', null, now()->subMinutes(2));
        $unread2 = $this->createNotificationFor($user, '未読2', null, now()->subMinute());

        // Act: 全件既読化を実行
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: リダイレクトされ、2件とも read_at が入っていることを確認
        $response->assertStatus(302);
        $this->assertNotNull($unread1->fresh()->read_at);
        $this->assertNotNull($unread2->fresh()->read_at);
    }

    public function test_既読済み通知の元のread_atが上書きされない(): void
    {
        // Arrange: 既読済み通知（固定日時）と未読通知を用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $originalReadAt = Carbon::parse('2026-12-20 09:30:00');
        $readNotification = $this->createNotificationFor($user, '既読済み', $originalReadAt, now()->subHour());
        $unreadNotification = $this->createNotificationFor($user, '未読', null, now()->subMinute());

        // Act: 全件既読化を実行
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: 既読済みは元のまま維持され、未読のみ既読化されることを確認
        $response->assertStatus(302);
        $this->assertTrue($originalReadAt->equalTo($readNotification->fresh()->read_at));
        $this->assertNotNull($unreadNotification->fresh()->read_at);
    }

    public function test_他人宛の未読通知は既読化されない(): void
    {
        // Arrange: 本人宛と他人宛の未読通知をそれぞれ用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);
        $ownUnread = $this->createNotificationFor($user, '自分の未読', null, now()->subMinute());
        $otherUnread = $this->createNotificationFor($other, '他人の未読', null, now()->subMinute());

        // Act: 本人として全件既読化を実行
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: 本人宛のみ既読化され、他人宛は未読のまま維持されることを確認
        $response->assertStatus(302);
        $this->assertNotNull($ownUnread->fresh()->read_at);
        $this->assertNull($otherUnread->fresh()->read_at);
    }

    public function test_全件既読化後に通知一覧へリダイレクトされる(): void
    {
        // Arrange: 未読通知を1件用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '未読', null, now()->subMinute());

        // Act: 全件既読化を実行
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: 302 で通知一覧へ遷移することを確認
        $response->assertStatus(302);
        $response->assertRedirect(route('notifications.index'));
    }

    public function test_全件既読化後に成功フラッシュメッセージが表示される(): void
    {
        // Arrange: 未読通知を1件用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '未読', null, now()->subMinute());

        // Act: 全件既読化を実行
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: セッションのフラッシュ値と、遷移先画面での表示文言を確認
        $response->assertSessionHas('success', 'すべての通知を既読にしました。');

        $followResponse = $this->actingAs($user)->get(route('notifications.index'));
        $followResponse->assertOk();
        $followResponse->assertSee('すべての通知を既読にしました。');
    }

    public function test_未読通知が0件のときも正常にリダイレクトされる(): void
    {
        // Arrange: 既読済み通知のみを用意（未読0件）
        $user = User::factory()->create(['role' => UserRole::Student]);
        $originalReadAt = Carbon::parse('2026-12-20 09:30:00');
        $readNotification = $this->createNotificationFor($user, '既読のみ', $originalReadAt, now()->subHour());

        // Act: 全件既読化エンドポイントを直接呼び出し
        $response = $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        // Assert: 正常リダイレクト・フラッシュ付与・既読日時維持を確認
        $response->assertStatus(302);
        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', 'すべての通知を既読にしました。');
        $this->assertTrue($originalReadAt->equalTo($readNotification->fresh()->read_at));
    }

    public function test_全件既読化後に一覧画面で未読件数が0になる(): void
    {
        // Arrange: 未読通知2件を用意
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '未読1', null, now()->subMinutes(2));
        $this->createNotificationFor($user, '未読2', null, now()->subMinute());

        // Act: 全件既読化後に通知一覧を取得
        $this->actingAs($user)
            ->post(route('notifications.markAllAsRead'));

        $response = $this->actingAs($user)
            ->get(route('notifications.index'));

        // Assert: 未読件数0・空メッセージ表示・ボタン非表示を確認
        $response->assertOk();
        $response->assertViewHas('unreadCount', 0);
        $response->assertSee('未読の通知はありません。');
        $response->assertDontSee('全件既読にする');
    }

    // テスト用通知レコードを作成するヘルパー
    private function createNotificationFor(
        User $user,
        string $title,
        ?Carbon $readAt,
        Carbon $createdAt
    ): DatabaseNotification {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => [
                'title' => $title,
                'body' => 'テスト本文',
                'notification_type' => 'chat_message_received',
            ],
            'read_at' => $readAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
