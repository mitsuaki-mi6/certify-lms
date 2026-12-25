<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReplyReceivedNotification; // 20261225 MN
use App\Services\NotificationEligibilityService; // 20261225 MN
use Illuminate\Support\Facades\DB; // 20261225 MN

/**
 * 質問スレッドへの回答投稿処理を行う Action。
 *
 * 対象スレッドと投稿ユーザー、回答本文から新しい回答レコードを作成する。
 *
 * @param  array{
 *     body: string,
 * }  $attributes
 */
final class StoreAction
{
    public function __construct(
        // 20261225 MN: 通知対象判定 Service を追記
        private readonly NotificationEligibilityService $notificationEligibility,
    ) {}

    public function __invoke(QaThread $thread, User $user, array $attributes): QaReply
    {
        return DB::transaction(function () use ($thread, $user, $attributes): QaReply {
            // 対象スレッドに紐づく回答レコードを作成する
            $reply = QaReply::query()->create([
                'qa_thread_id' => $thread->id,
                'user_id' => $user->id,
                'body' => $attributes['body'],
            ]);

            // 20261225 MN: 投稿者以外の受講中当事者（スレッド作成者・既存回答者）へ通知を配信
            DB::afterCommit(function () use ($thread, $user, $reply): void {
                $recipients = collect([$thread->loadMissing('user')->user])
                    ->merge(
                        $thread->replies()
                            ->with('user')
                            ->get()
                            ->pluck('user')
                    )
                    ->filter(static fn (mixed $candidate): bool => $candidate instanceof User)
                    ->unique('id')
                    ->values();

                $eligibleRecipients = $this->notificationEligibility->filterEligible(
                    $recipients,
                    $user->id,
                );

                if ($eligibleRecipients === []) {
                    return;
                }

                $preview = mb_strimwidth($reply->body, 0, 100, '...');
                $url = route('qa-board.show', $thread);

                $notification = new QaReplyReceivedNotification(
                    title: 'Q&A に新しい回答が投稿されました',
                    message: "「{$thread->title}」に{$user->name}さんから回答がありました。",
                    url: $url,
                    bodyPreview: $preview,
                    body: $reply->body,
                    meta: [
                        'qa_thread_id' => $thread->id,
                        'qa_reply_id' => $reply->id,
                        'sender_user_id' => $user->id,
                    ],
                );

                foreach ($eligibleRecipients as $recipient) {
                    $recipient->notify($notification);
                }
            });

            return $reply;
        });
    }
}
