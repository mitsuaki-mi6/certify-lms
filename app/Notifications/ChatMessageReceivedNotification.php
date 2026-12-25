<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * チャット新着メッセージ受信通知。
 */
final class ChatMessageReceivedNotification extends BasePortalNotification
{
    protected function notificationType(): string
    {
        return 'chat_message_received';
    }
}
