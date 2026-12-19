<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプランアーカイブ解除を行う Action。
 *
 * アーカイブ（Archived）状態のプランを下書き（Draft）へ戻す。
 */
final class UnarchiveAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, Plan $plan): Plan
    {
        // アーカイブ（Archived）以外からの下書き戻し遷移は拒否する
        if ($plan->status !== PlanStatus::Archived) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): Plan {
            // ステータスを下書き（Draft）へ更新し、最終更新者を記録
            $plan->update([
                'status' => PlanStatus::Draft,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
