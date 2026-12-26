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
 * 通知一覧（GET /notifications）の表示内容・絞り込み・ページネーションを検証する Feature テスト。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_自分宛の通知のみ一覧に表示され他人宛の通知は表示されない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);

        $ownNotification = $this->createNotificationFor($user, '自分の通知タイトル', null, now());
        $otherNotification = $this->createNotificationFor($other, '他人の通知タイトル', null, now());

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertSee('自分の通知タイトル');
        $response->assertDontSee('他人の通知タイトル');
        $response->assertViewHas('notifications', function ($paginator) use ($ownNotification, $otherNotification): bool {
            $ids = $paginator->getCollection()->pluck('id')->all();

            return in_array($ownNotification->id, $ids, true)
                && ! in_array($otherNotification->id, $ids, true);
        });
    }

    public function test_通知が作成日時の降順で表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);

        $oldest = $this->createNotificationFor($user, '最も古い通知', null, Carbon::parse('2026-12-01 10:00:00'));
        $middle = $this->createNotificationFor($user, '中間の通知', null, Carbon::parse('2026-12-02 10:00:00'));
        $newest = $this->createNotificationFor($user, '最新の通知', null, Carbon::parse('2026-12-03 10:00:00'));

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertSeeInOrder([
            '最新の通知',
            '中間の通知',
            '最も古い通知',
        ]);
        $response->assertViewHas('notifications', function ($paginator) use ($newest, $middle, $oldest): bool {
            $ids = $paginator->getCollection()->pluck('id')->all();

            return $ids === [$newest->id, $middle->id, $oldest->id];
        });
    }

    public function test_タブ未指定時は全件が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $unread = $this->createNotificationFor($user, '未読通知', null, now()->subMinute());
        $read = $this->createNotificationFor($user, '既読通知', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertViewHas('tab', 'all');
        $response->assertSee('未読通知');
        $response->assertSee('既読通知');
        $response->assertViewHas('notifications', function ($paginator) use ($unread, $read): bool {
            $ids = $paginator->getCollection()->pluck('id')->all();

            return in_array($unread->id, $ids, true)
                && in_array($read->id, $ids, true);
        });
    }

    public function test_tab_all指定時は全件が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $unread = $this->createNotificationFor($user, '未読通知', null, now()->subMinute());
        $read = $this->createNotificationFor($user, '既読通知', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications?tab=all');

        // Assert
        $response->assertOk();
        $response->assertViewHas('tab', 'all');
        $response->assertSee('未読通知');
        $response->assertSee('既読通知');
        $response->assertViewHas('notifications', function ($paginator) use ($unread, $read): bool {
            $ids = $paginator->getCollection()->pluck('id')->all();

            return in_array($unread->id, $ids, true)
                && in_array($read->id, $ids, true);
        });
    }

    public function test_tab_unread指定時は未読通知のみが表示され既読通知は表示されない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $unread = $this->createNotificationFor($user, '未読通知', null, now()->subMinute());
        $read = $this->createNotificationFor($user, '既読通知', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications?tab=unread');

        // Assert
        $response->assertOk();
        $response->assertViewHas('tab', 'unread');
        $response->assertSee('未読通知');
        $response->assertDontSee('既読通知');
        $response->assertViewHas('notifications', function ($paginator) use ($unread, $read): bool {
            $ids = $paginator->getCollection()->pluck('id')->all();

            return in_array($unread->id, $ids, true)
                && ! in_array($read->id, $ids, true);
        });
    }

    public function test_不正なtab指定時はallにフォールバックしエラー表示されない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '未読通知', null, now()->subMinute());
        $this->createNotificationFor($user, '既読通知', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications?tab=invalid');

        // Assert
        $response->assertOk();
        $response->assertSessionHasNoErrors();
        $response->assertViewHas('tab', 'all');
        $response->assertSee('未読通知');
        $response->assertSee('既読通知');
    }

    public function test_未読件数が1件以上のとき未読件数と全件既読ボタンが表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '未読1', null, now()->subMinutes(2));
        $this->createNotificationFor($user, '未読2', null, now()->subMinute());
        $this->createNotificationFor($user, '既読1', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertViewHas('unreadCount', 2);
        $response->assertSee('2');
        $response->assertSee('全件既読にする');
    }

    public function test_未読件数が0件のとき未読なし文言が表示され全件既読ボタンは非表示になる(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $this->createNotificationFor($user, '既読1', now()->subHour(), now());

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertViewHas('unreadCount', 0);
        $response->assertSee('未読の通知はありません。');
        $response->assertDontSee('全件既読にする');
    }

    public function test_通知が0件のとき空状態が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertSee('通知はありません');
    }

    public function test_20件以下ではページネーションリンクが表示されない(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $baseTime = Carbon::parse('2026-12-10 12:00:00');

        for ($i = 1; $i <= 20; $i++) {
            $this->createNotificationFor(
                $user,
                "通知{$i}",
                null,
                $baseTime->copy()->addSeconds($i)
            );
        }

        // Act
        $response = $this->actingAs($user)->get('/notifications');

        // Assert
        $response->assertOk();
        $response->assertViewHas('notifications', fn ($paginator): bool => ! $paginator->hasPages());
    }

    public function test_21件以上で1ページ目20件と2ページ目1件が表示される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $baseTime = Carbon::parse('2026-12-10 12:00:00');

        for ($i = 1; $i <= 21; $i++) {
            $this->createNotificationFor(
                $user,
                "通知{$i}",
                null,
                $baseTime->copy()->addSeconds($i)
            );
        }

        // Act & Assert (1ページ目: 20件)
        $page1 = $this->actingAs($user)->get('/notifications?page=1');
        $page1->assertOk();
        $page1->assertViewHas('notifications', fn ($paginator): bool => $paginator->count() === 20 && $paginator->total() === 21);

        // Act & Assert (2ページ目: 1件)
        $page2 = $this->actingAs($user)->get('/notifications?page=2');
        $page2->assertOk();
        $page2->assertViewHas('notifications', fn ($paginator): bool => $paginator->count() === 1 && $paginator->total() === 21);
    }

    public function test_ページ遷移後もtab_unreadの条件が維持される(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => UserRole::Student]);
        $baseTime = Carbon::parse('2026-12-10 12:00:00');

        for ($i = 1; $i <= 21; $i++) {
            $this->createNotificationFor(
                $user,
                "未読通知{$i}",
                null,
                $baseTime->copy()->addSeconds($i)
            );
        }

        $this->createNotificationFor(
            $user,
            '既読通知_除外対象',
            $baseTime->copy()->addMinutes(5),
            $baseTime->copy()->addMinutes(5)
        );

        // Act
        $response = $this->actingAs($user)->get('/notifications?tab=unread&page=2');

        // Assert
        $response->assertOk();
        $response->assertViewHas('tab', 'unread');
        $response->assertDontSee('既読通知_除外対象');
        $response->assertViewHas('notifications', function ($paginator): bool {
            return $paginator->currentPage() === 2
                && $paginator->count() === 1
                && $paginator->total() === 21
                && $paginator->getCollection()->every(fn ($item): bool => $item->read_at === null);
        });
    }

    private function createNotificationFor(
        User $user,
        string $title,
        ?Carbon $readAt,
        Carbon $createdAt
    ): DatabaseNotification {
        $notification = DatabaseNotification::query()->create([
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

        return $notification;
    }
}
