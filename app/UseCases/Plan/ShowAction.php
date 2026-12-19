<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\UserStatus;
use App\Models\Plan;

/**
 * 管理者向けのプラン詳細表示に必要なデータを整形して返す Action。
 *
 * 作成者・最終更新者および紐づく受講者一覧（退会済み除外）と受講者数を読み込む。
 *
 * @return array{
 *     plan: Plan,
 * }
 */
final class ShowAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(Plan $plan): array
    {
        // 詳細表示で参照する作成者・最終更新者・受講者一覧・受講者数（退会済み除外）を読み込む
        $plan->load([
            'createdBy',
            'updatedBy',
            'users' => static function ($query): void {
                $query->where('status', '!=', UserStatus::Withdrawn->value)
                    ->orderBy('id');
            },
        ])->loadCount([
            'users' => static function ($query): void {
                $query->where('status', '!=', UserStatus::Withdrawn->value);
            },
        ]);

        return [
            'plan' => $plan,
        ];
    }
}
