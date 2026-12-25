<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * Q&A 回答受信通知。
 */
final class QaReplyReceivedNotification extends BasePortalNotification
{
    protected function notificationType(): string
    {
        return 'qa_reply_received';
    }
}
