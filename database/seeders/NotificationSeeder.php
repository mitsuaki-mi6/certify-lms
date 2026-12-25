<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * 通知基盤（S-B-04）用 DatabaseNotification シーダー。
 *
 * 設計思想:
 *
 * 1. **対象ロール限定**: 受講生・コーチのみに投入し、管理者（admin）は仕様どおり対象外とする。
 * 2. **固定アカウント厚め投入**: `student@certify-lms.test` / `coach@certify-lms.test` に
 *    各 24 件を投入し、一覧（20件/ページ）・ページネーション・未読タブを実機確認できるようにする。
 * 3. **種別・既読状態の混在**: `chat_message_received` / `qa_reply_received` /
 *    `meeting_reserved` / `meeting_canceled` を散らし、既読・未読（read_at）を混在させる。
 * 4. **再実行耐性**: 既存通知が 1 件以上あるユーザーはスキップし、重複投入を防ぐ。
 *
 * 依存順序: UserSeeder → 本 Seeder（DatabaseSeeder の末尾で呼び出し）。
 */
final class NotificationSeeder extends Seeder
{
    private const PER_USER_COUNT = 24;

    public function run(): void
    {
        // 20261225 MN: 固定の受講生・コーチに既読/未読・各種別を混在させて投入
        $emails = [
            'student@certify-lms.test',
            'coach@certify-lms.test',
        ];

        $users = User::query()
            ->whereIn('email', $emails)
            ->where('role', '!=', UserRole::Admin->value)
            ->get();

        foreach ($users as $user) {
            $this->seedForUser($user);
        }
    }

    private function seedForUser(User $user): void
    {
        $exists = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->exists();

        if ($exists) {
            return;
        }

        $templates = $this->templates();
        $baseTime = now()->subDays(10);

        for ($i = 0; $i < self::PER_USER_COUNT; $i++) {
            $template = $templates[$i % count($templates)];
            $createdAt = $baseTime->copy()->addHours($i * 6);
            $isRead = $i % 3 === 0;

            $body = $template['body'].'（#'.($i + 1).'）';
            $routeName = $this->resolveRouteName($user, $template);

            DatabaseNotification::query()->create([
                'id' => (string) Str::uuid(),
                'type' => $template['type_class'],
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->getKey(),
                'data' => [
                    'title' => $template['title'],
                    'message' => $template['message'],
                    'body_preview' => Str::limit($body, 80),
                    'body' => $body,
                    'notification_type' => $template['notification_type'],
                    'url' => route($routeName),
                ],
                'read_at' => $isRead ? $createdAt->copy()->addMinutes(30) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }

    /**
     * @param  array{
     *     type_class: string,
     *     notification_type: string,
     *     title: string,
     *     message: string,
     *     body: string,
     *     route_name: string,
     *     coach_route_name?: string
     * }  $template
     */
    private function resolveRouteName(User $user, array $template): string
    {
        if ($user->role === UserRole::Coach && isset($template['coach_route_name'])) {
            return $template['coach_route_name'];
        }

        return $template['route_name'];
    }

    /**
     * @return array<int, array{
     *     type_class: string,
     *     notification_type: string,
     *     title: string,
     *     message: string,
     *     body: string,
     *     route_name: string,
     *     coach_route_name?: string
     * }>
     */
    private function templates(): array
    {
        return [
            [
                'type_class' => 'App\\Notifications\\ChatMessageReceivedNotification',
                'notification_type' => 'chat_message_received',
                'title' => 'チャットに新着メッセージがあります',
                'message' => '担当ルームに新しいメッセージが届きました。',
                'body' => "チャットルームに新着メッセージが投稿されました。\n内容を確認して返信してください。",
                'route_name' => 'chat.index',
            ],
            [
                'type_class' => 'App\\Notifications\\QaReplyReceivedNotification',
                'notification_type' => 'qa_reply_received',
                'title' => '質問掲示板に回答がつきました',
                'message' => '投稿した質問に回答が追加されました。',
                'body' => "質問スレッドに新しい回答が投稿されました。\n解説を確認してください。",
                'route_name' => 'qa-board.index',
            ],
            [
                'type_class' => 'App\\Notifications\\MeetingReservedNotification',
                'notification_type' => 'meeting_reserved',
                'title' => '面談予約が確定しました',
                'message' => '面談の予約が完了しました。',
                'body' => "面談予約が確定しました。\n日時と参加URLを事前にお確かめください。",
                'route_name' => 'meetings.index',
                'coach_route_name' => 'coach.meetings.index',
            ],
            [
                'type_class' => 'App\\Notifications\\MeetingCanceledNotification',
                'notification_type' => 'meeting_canceled',
                'title' => '面談予約がキャンセルされました',
                'message' => '予定されていた面談がキャンセルされました。',
                'body' => "面談予約がキャンセルされました。\n必要に応じて再予約をご検討ください。",
                'route_name' => 'meetings.index',
                'coach_route_name' => 'coach.meetings.index',
            ],
        ];
    }
}
