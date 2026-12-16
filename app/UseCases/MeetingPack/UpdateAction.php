<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パック編集・更新を行う Action。
 *
 * 既存の面談パック情報を更新し、更新後のモデルインスタンスを返す。
 */
final class UpdateAction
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
    public function __invoke(User $actor, MeetingPack $plan, array $attributes): MeetingPack
    {
        return DB::transaction(static function () use ($actor, $plan, $attributes): MeetingPack {
            // 空文字は null として正規化
            $description = isset($attributes['description']) && $attributes['description'] !== ''
                ? (string) $attributes['description']
                : null;

            $stripePriceId = isset($attributes['stripe_price_id']) && $attributes['stripe_price_id'] !== ''
                ? (string) $attributes['stripe_price_id']
                : null;

            // 並び順が未指定の場合は 0 にフォールバック
            $sortOrder = isset($attributes['sort_order']) && $attributes['sort_order'] !== ''
                ? (int) $attributes['sort_order']
                : 0;

            // ステータスは維持しつつ、入力内容と最終更新者を反映
            $plan->update([
                'name' => (string) $attributes['name'],
                'description' => $description,
                'meeting_count' => (int) $attributes['meeting_count'],
                'price' => (int) $attributes['price'],
                'stripe_price_id' => $stripePriceId,
                'sort_order' => $sortOrder,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
