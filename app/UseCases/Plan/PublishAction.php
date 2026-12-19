<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプラン公開を行う Action。
 *
 * 下書き（Draft）状態のプランを公開中（Published）へ遷移させる。
 */
final class PublishAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, Plan $plan): Plan
    {
        // 下書き（Draft）以外からの公開遷移は拒否する
        if ($plan->status !== PlanStatus::Draft) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): Plan {
            // ステータスを公開中（Published）へ更新し、最終更新者を記録
            $plan->update([
                'status' => PlanStatus::Published,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
