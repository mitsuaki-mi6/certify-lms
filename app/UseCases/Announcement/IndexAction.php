<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 管理者お知らせの配信履歴一覧を取得する Action。
 *
 * 配信日時（降順）・作成日時（降順）でページネーション取得する。
 */
final class IndexAction
{
    /**
     * @return LengthAwarePaginator<int, Announcement>
     */
    public function __invoke(int $perPage = 20): LengthAwarePaginator
    {
        return Announcement::query()
            ->with(['targetCertification', 'targetUser', 'createdBy'])
            ->orderByDesc('dispatched_at')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
