<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * /notifications/* の認証・ロール制御・所有者認可・存在確認を検証する Feature テスト。
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーは通知一覧からログイン画面へリダイレクトされる(): void
    {
        // Act
        $response = $this->get('/notifications');

        // Assert
        $response->assertRedirect('/login');
    }

    public function test_未認証ユーザーは通知詳細からログイン画面へリダイレクトされる(): void
    {
        // Arrange
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->get("/notifications/{$notification->id}");

        // Assert
        $response->assertRedirect('/login');
    }

    public function test_未認証ユーザーは個別既読化からログイン画面へリダイレクトされ通知が更新されない(): void
    {
        // Arrange
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect('/login');
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_未認証ユーザーは全件既読化からログイン画面へリダイレクトされ通知が更新されない(): void
    {
        // Arrange
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->post('/notifications/read-all');

        // Assert
        $response->assertRedirect('/login');
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_管理者は通知一覧にアクセスすると403になる(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Act
        $response = $this->actingAs($admin)->get('/notifications');

        // Assert
        $response->assertStatus(403);
    }

    public function test_管理者は通知詳細にアクセスすると403になる(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->actingAs($admin)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertStatus(403);
    }

    public function test_管理者は個別既読化を実行すると403になり通知が更新されない(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->actingAs($admin)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertStatus(403);
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_管理者は全件既読化を実行すると403になり通知が更新されない(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $owner = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($owner);

        // Act
        $response = $this->actingAs($admin)->post('/notifications/read-all');

        // Assert
        $response->assertStatus(403);
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_他人宛の通知詳細は閲覧できず403になる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($other);

        // Act
        $response = $this->actingAs($student)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertStatus(403);
    }

    public function test_他人宛の通知は個別既読化できず403になり既読日時が更新されない(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $other = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($other);

        // Act
        $response = $this->actingAs($student)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertStatus(403);
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_存在しない通知_i_dの詳細は404になる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $missingId = (string) Str::uuid();

        // Act
        $response = $this->actingAs($student)->get("/notifications/{$missingId}");

        // Assert
        $response->assertStatus(404);
    }

    public function test_存在しない通知_i_dの個別既読化は404になる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $missingId = (string) Str::uuid();

        // Act
        $response = $this->actingAs($student)->post("/notifications/{$missingId}/read");

        // Assert
        $response->assertStatus(404);
    }

    public function test_受講生は本人宛の通知一覧にアクセスできる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);

        // Act
        $response = $this->actingAs($student)->get('/notifications');

        // Assert
        $response->assertOk();
    }

    public function test_受講生は本人宛の通知詳細にアクセスできる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($student);

        // Act
        $response = $this->actingAs($student)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
    }

    public function test_受講生は本人宛の通知を個別既読化できる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($student);

        // Act
        $response = $this->actingAs($student)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_受講生は本人宛の通知を全件既読化できる(): void
    {
        // Arrange
        $student = User::factory()->create(['role' => UserRole::Student]);
        $notification = $this->createNotificationFor($student);

        // Act
        $response = $this->actingAs($student)->post('/notifications/read-all');

        // Assert
        $response->assertRedirect(route('notifications.index'));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_コーチは本人宛の通知一覧にアクセスできる(): void
    {
        // Arrange
        $coach = User::factory()->create(['role' => UserRole::Coach]);

        // Act
        $response = $this->actingAs($coach)->get('/notifications');

        // Assert
        $response->assertOk();
    }

    public function test_コーチは本人宛の通知詳細にアクセスできる(): void
    {
        // Arrange
        $coach = User::factory()->create(['role' => UserRole::Coach]);
        $notification = $this->createNotificationFor($coach);

        // Act
        $response = $this->actingAs($coach)->get("/notifications/{$notification->id}");

        // Assert
        $response->assertOk();
    }

    public function test_コーチは本人宛の通知を個別既読化できる(): void
    {
        // Arrange
        $coach = User::factory()->create(['role' => UserRole::Coach]);
        $notification = $this->createNotificationFor($coach);

        // Act
        $response = $this->actingAs($coach)->post("/notifications/{$notification->id}/read");

        // Assert
        $response->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_コーチは本人宛の通知を全件既読化できる(): void
    {
        // Arrange
        $coach = User::factory()->create(['role' => UserRole::Coach]);
        $notification = $this->createNotificationFor($coach);

        // Act
        $response = $this->actingAs($coach)->post('/notifications/read-all');

        // Assert
        $response->assertRedirect(route('notifications.index'));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    private function createNotificationFor(User $user): DatabaseNotification
    {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => [
                'title' => 'テスト通知',
                'body' => 'テスト本文',
                'notification_type' => 'chat_message_received',
            ],
            'read_at' => null,
        ]);
    }
}
