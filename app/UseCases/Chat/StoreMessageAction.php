<?php

declare(strict_types=1);

namespace App\UseCases\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use App\Notifications\ChatMessageReceivedNotification; // 20261225 MN
use App\Services\NotificationEligibilityService; // 20261225 MN
use Illuminate\Support\Facades\DB;

/**
 * ChatRoom にメッセージを INSERT し、送信者の既読時刻を更新したうえで Broadcast を発火する Action。
 *
 * - INSERT 後、ChatMessage::booted() が `chat_rooms.last_message_at` を denormalize 更新する
 * - 送信者自身の `ChatMember.last_read_at = now()` を UPDATE(自分のメッセージは未読としてカウントしない)
 * - 通信失敗が DB 整合性に波及しないよう Pusher Broadcast は `DB::afterCommit()` で送る
 * - 担当コーチ未割当の判定は Controller 側で実施済(`CertificationCoachNotAssignedForChatException` 振り分け)
 */
final class StoreMessageAction
{
    public function __construct(
        // 20261225 MN: 通知対象判定 Service を追記
        private readonly NotificationEligibilityService $notificationEligibility,
    ) {}

    /**
     * @param array{body: string} $validated
     */
    public function __invoke(User $sender, ChatRoom $room, array $validated): ChatMessage
    {
        return DB::transaction(function () use ($sender, $room, $validated) {
            $message = ChatMessage::create([
                'chat_room_id' => $room->id,
                'sender_user_id' => $sender->id,
                'body' => $validated['body'],
            ]);

            ChatMember::query()
                ->where('chat_room_id', $room->id)
                ->where('user_id', $sender->id)
                ->update(['last_read_at' => now()]);

            DB::afterCommit(function () use ($sender, $room, $message): void {
                broadcast(new ChatMessageSent($message->load('sender')))->toOthers();

                // 20261225 MN: 送信者以外の受講中メンバーへチャット新着通知を配信
                $recipients = $room->members()
                    ->with('user')
                    ->get()
                    ->pluck('user')
                    ->filter(static fn (mixed $user): bool => $user instanceof User);

                $eligibleRecipients = $this->notificationEligibility->filterEligible(
                    $recipients,
                    $sender->id,
                );

                if ($eligibleRecipients === []) {
                    return;
                }

                $preview = mb_strimwidth($message->body, 0, 100, '...');
                $url = route('chat.show', $room);

                $notification = new ChatMessageReceivedNotification(
                    title: '新しいチャットメッセージが届きました',
                    message: "{$sender->name}さんからメッセージが送信されました。",
                    url: $url,
                    bodyPreview: $preview,
                    body: $message->body,
                    meta: [
                        'chat_room_id' => $room->id,
                        'chat_message_id' => $message->id,
                        'sender_user_id' => $sender->id,
                    ],
                );

                foreach ($eligibleRecipients as $recipient) {
                    $recipient->notify($notification);
                }
            });

            return $message;
        });
    }
}
