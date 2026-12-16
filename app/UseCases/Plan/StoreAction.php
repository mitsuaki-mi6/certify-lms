<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプラン新規作成処理を行う Action。
 *
 * 下書き（Draft）状態のプランを登録し、作成者および最終更新者を記録する。
 *
 * @param  array{
 *     name: string,
 *     description?: string|null,
 *     duration_days: int|string,
 *     default_meeting_quota: int|string,
 *     sort_order?: int|string|null,
 * }  $data
 */
final class StoreAction
{
    /**
     * @param array<string, mixed> $data
     */
    public function __invoke(array $data, User $actor): Plan
    {
        return DB::transaction(static function () use ($data, $actor): Plan {
            // 並び順が未指定または空文字の場合は 0 に正規化
            $sortOrder = isset($data['sort_order']) && $data['sort_order'] !== ''
                ? (int) $data['sort_order']
                : 0;

            // 初期ステータスを下書き（Draft）としてプランを登録
            return Plan::query()->create([
                'name' => (string) $data['name'],
                'description' => $data['description'] ?? null,
                'duration_days' => (int) $data['duration_days'],
                'default_meeting_quota' => (int) $data['default_meeting_quota'],
                'status' => PlanStatus::Draft,
                'sort_order' => $sortOrder,
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);
        });
    }
}
