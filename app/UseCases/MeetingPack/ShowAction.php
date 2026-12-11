<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use App\Models\Payment;

/**
 * 管理者向けの面談パック詳細表示用データを準備する Action。
 *
 * メタ情報用の作成者・更新者と、購入履歴および購入者情報を読み込む。
 *
 * @return array{
 *     plan: MeetingPack,
 * }
 */
final class ShowAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(MeetingPack $plan): array
    {
        // メタ情報表示用の作成者・更新者を読み込む
        $relations = ['createdBy', 'updatedBy'];

        // Payment モデルおよび payments リレーションが利用可能な場合のみ、購入履歴と購入者情報を読み込む
        if (class_exists(Payment::class) && method_exists($plan, 'payments')) {
            $relations['payments'] = static function ($query): void {
                $query->with('user')
                    ->latest('paid_at')
                    ->latest('id');
            };
        }

        // すでに読み込み済みのリレーションは重複取得しない
        $plan->loadMissing($relations);

        return [
            'plan' => $plan,
        ];
    }
}
