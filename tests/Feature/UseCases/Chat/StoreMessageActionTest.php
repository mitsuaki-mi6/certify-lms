<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Chat;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\ChatMessageSent;
use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ChatMessageReceivedNotification;
use App\UseCases\Chat\StoreMessageAction; // 20261226 追加 MN
use Illuminate\Foundation\Testing\RefreshDatabase; // 20261226 追加 MN
use Illuminate\Support\Facades\Event; // 20261226 追加 MN
use Illuminate\Support\Facades\Mail; // 20261226 追加 MN
use Illuminate\Support\Facades\Notification; // 20261226 追加 MN
use Tests\TestCase;

/**
 * StoreMessageAction の責務:
 *
 * - ChatMessage INSERT + 送信者の ChatMember.last_read_at = now() 更新
 * - DB::afterCommit() で ChatMessageSent broadcast を発火
 * - シグネチャは `__invoke(User, ChatRoom, array)`(E-3 撤回後の単一形態)
 */
class StoreMessageActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_insert_message_and_update_sender_last_read_at(): void
    {
        Event::fake([ChatMessageSent::class]);

        $sender = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $enrollment = Enrollment::factory()->for($sender)->create();
        $room = ChatRoom::factory()->for($enrollment)->create();

        $senderMember = ChatMember::factory()->create([
            'chat_room_id' => $room->id,
            'user_id' => $sender->id,
            'last_read_at' => null,
        ]);
        ChatMember::factory()->create([
            'chat_room_id' => $room->id,
            'user_id' => $coach->id,
            'last_read_at' => null,
        ]);

        $message = app(StoreMessageAction::class)($sender, $room, ['body' => 'こんにちは']);

        $this->assertDatabaseHas('chat_messages', [
            'id' => $message->id,
            'chat_room_id' => $room->id,
            'sender_user_id' => $sender->id,
            'body' => 'こんにちは',
        ]);
        $this->assertNotNull($senderMember->fresh()->last_read_at);

        Event::assertDispatched(ChatMessageSent::class);
    }

    public function test_signature_is_user_chat_room_array(): void
    {
        $reflection = new \ReflectionMethod(StoreMessageAction::class, '__invoke');
        $params = $reflection->getParameters();

        $this->assertCount(3, $params);
        $this->assertSame(User::class, $params[0]->getType()?->getName());
        $this->assertSame(ChatRoom::class, $params[1]->getType()?->getName());
        $this->assertSame('array', $params[2]->getType()?->getName());
    }

    public function test_送信時に相手方へチャット新着通知とメールが発火する(): void  // 20261226  追加　MN
    {
        // Arrange: 送信者（受講生）と相手方（コーチ・別受講生）のチャットルームを作成
        Event::fake([ChatMessageSent::class]);
        Notification::fake();
        Mail::fake();

        $sender = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $otherStudent = User::factory()->student()->inProgress()->create();
        $room = $this->createRoomWithMembers($sender, [$sender, $coach, $otherStudent]);

        // Act: メッセージ送信 Action を実行
        app(StoreMessageAction::class)($sender, $room, ['body' => '連絡です']);

        // Assert: 相手方のみに database/mail チャネルで通知されることを確認
        foreach ([$coach, $otherStudent] as $recipient) {
            Notification::assertSentTo(
                $recipient,
                ChatMessageReceivedNotification::class,
                function (ChatMessageReceivedNotification $notification, array $channels) use ($recipient): bool {
                    $data = $notification->toArray($recipient);

                    return $channels === ['database', 'mail']
                        && ($data['notification_type'] ?? null) === 'chat_message_received';
                }
            );
        }
    }

    public function test_送信者本人には通知とメールが発火しない(): void  // 20261226  追加　MN
    {
        // Arrange: 送信者とコーチが参加するチャットルームを作成
        Event::fake([ChatMessageSent::class]);
        Notification::fake();
        Mail::fake();

        $sender = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $room = $this->createRoomWithMembers($sender, [$sender, $coach]);

        // Act: メッセージ送信 Action を実行
        app(StoreMessageAction::class)($sender, $room, ['body' => '自分の投稿']);

        // Assert: 送信者本人には通知されないことを確認
        Notification::assertNotSentTo($sender, ChatMessageReceivedNotification::class);
    }

    public function test_退会済みとadminメンバーには通知とメールが発火しない(): void  // 20261226  追加　MN
    {
        // Arrange: 送信者・コーチに加え、退会済みと admin をメンバーに追加
        Event::fake([ChatMessageSent::class]);
        Notification::fake();
        Mail::fake();

        $sender = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $withdrawn = User::factory()->coach()->create([
            'status' => UserStatus::Withdrawn,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $room = $this->createRoomWithMembers($sender, [$sender, $coach, $withdrawn, $admin]);

        // Act: メッセージ送信 Action を実行
        app(StoreMessageAction::class)($sender, $room, ['body' => '除外確認']);

        // Assert: 退会済み・admin には通知されず、適格なコーチには通知されることを確認
        Notification::assertNotSentTo($withdrawn, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($admin, ChatMessageReceivedNotification::class);
        Notification::assertSentTo($coach, ChatMessageReceivedNotification::class);
    }

    // テスト用チャットルームとメンバーレコードを作成するヘルパー  20261226  追加　MN
    private function createRoomWithMembers(User $owner, array $members): ChatRoom
    {
        $enrollment = Enrollment::factory()->for($owner)->create();
        $room = ChatRoom::factory()->for($enrollment)->create();

        foreach ($members as $member) {
            ChatMember::factory()->create([
                'chat_room_id' => $room->id,
                'user_id' => $member->id,
                'last_read_at' => null,
            ]);
        }

        return $room;
    }
}
