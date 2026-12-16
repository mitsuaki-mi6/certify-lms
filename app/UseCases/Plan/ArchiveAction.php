<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプランアーカイブを行う Action。
 *
 * 公開中（Published）状態のプランをアーカイブ（Archived）へ遷移させる。
 */
final class ArchiveAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, Plan $plan): Plan
    {
        // 公開中（Published）以外からのアーカイブ遷移は拒否する
        if ($plan->status !== PlanStatus::Published) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): Plan {
            // ステータスをアーカイブ（Archived）へ更新し、最終更新者を記録
            $plan->update([
                'status' => PlanStatus::Archived,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
