<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * 修了・完了承認通知。
 */
final class CompletionApprovedNotification extends BasePortalNotification
{
    protected function notificationType(): string
    {
        return 'completion_approved';
    }
}
