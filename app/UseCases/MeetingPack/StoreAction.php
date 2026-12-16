<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パック新規作成を行う Action。
 *
 * 下書き（Draft）状態で面談パックを登録し、作成したモデルインスタンスを返す。
 */
final class StoreAction
{
    /**
     * @param  array{
     *     name: string,
     *     description?: string|null,
     *     meeting_count: int|numeric-string,
     *     price: int|numeric-string,
     *     stripe_price_id?: string|null,
     *     sort_order?: int|numeric-string|null,
     * }  $attributes
     */
    public function __invoke(User $actor, array $attributes): MeetingPack
    {
        return DB::transaction(static function () use ($actor, $attributes): MeetingPack {
            // 空文字は null として正規化
            $description = isset($attributes['description']) && $attributes['description'] !== ''
                ? (string) $attributes['description']
                : null;

            $stripePriceId = isset($attributes['stripe_price_id']) && $attributes['stripe_price_id'] !== ''
                ? (string) $attributes['stripe_price_id']
                : null;

            // 並び順が未指定の場合は先頭（0）として扱う
            $sortOrder = isset($attributes['sort_order']) && $attributes['sort_order'] !== ''
                ? (int) $attributes['sort_order']
                : 0;

            // 新規作成時は必ず下書き（Draft）とし、作成者・更新者を記録
            return MeetingPack::query()->create([
                'name' => (string) $attributes['name'],
                'description' => $description,
                'meeting_count' => (int) $attributes['meeting_count'],
                'price' => (int) $attributes['price'],
                'stripe_price_id' => $stripePriceId,
                'sort_order' => $sortOrder,
                'status' => MeetingPackStatus::Draft,
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);
        });
    }
}
