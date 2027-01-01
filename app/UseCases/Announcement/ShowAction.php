<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Models\Announcement;

/**
 * 管理者お知らせの配信履歴詳細を取得する Action。
 */
final class ShowAction
{
    public function __invoke(Announcement $announcement): Announcement
    {
        return $announcement->loadMissing([
            'targetCertification',
            'targetUser',
            'createdBy',
        ]);
    }
}
