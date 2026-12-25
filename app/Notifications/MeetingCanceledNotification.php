<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * 面談予約キャンセル通知。
 */
final class MeetingCanceledNotification extends BasePortalNotification
{
    protected function notificationType(): string
    {
        return 'meeting_canceled';
    }
}
