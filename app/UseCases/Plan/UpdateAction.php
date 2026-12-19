<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプラン基本情報更新処理を行う Action。
 *
 * ステータスは変更せず、基本情報と最終更新者を更新する。
 *
 * @param  array{
 *     name: string,
 *     description?: string|null,
 *     duration_days: int|string,
 *     default_meeting_quota: int|string,
 *     sort_order?: int|string|null,
 * }  $data
 */
final class UpdateAction
{
    /**
     * @param array<string, mixed> $data
     */
    public function __invoke(Plan $plan, array $data, User $actor): Plan
    {
        return DB::transaction(static function () use ($plan, $data, $actor): Plan {
            // 並び順が未指定または空文字の場合は 0 に正規化
            $sortOrder = isset($data['sort_order']) && $data['sort_order'] !== ''
                ? (int) $data['sort_order']
                : 0;

            // ステータスは維持したまま基本情報と最終更新者を更新
            $plan->update([
                'name' => (string) $data['name'],
                'description' => $data['description'] ?? null,
                'duration_days' => (int) $data['duration_days'],
                'default_meeting_quota' => (int) $data['default_meeting_quota'],
                'sort_order' => $sortOrder,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
