<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * 面談予約確定通知。
 */
final class MeetingReservedNotification extends BasePortalNotification
{
    protected function notificationType(): string
    {
        return 'meeting_reserved';
    }
}
