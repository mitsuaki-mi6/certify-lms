<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Support\Str;

/**
 * 管理者お知らせ配信通知。
 */
final class AdminAnnouncementNotification extends BasePortalNotification
{
    public function __construct(
        string $announcementId,
        string $title,
        string $body,
        ?string $url = null,
        ?string $bodyPreview = null,
        array $meta = [],
    ) {
        $preview = $bodyPreview ?? Str::limit(strip_tags($body), 120);
        $resolvedMeta = array_merge([
            'announcement_id' => $announcementId,
        ], $meta);

        parent::__construct(
            title: $title,
            message: '運営からのお知らせが届きました。',
            url: $url,
            bodyPreview: $preview,
            body: $body,
            meta: $resolvedMeta,
        );
    }

    protected function notificationType(): string
    {
        return 'admin_announcement';
    }
}
