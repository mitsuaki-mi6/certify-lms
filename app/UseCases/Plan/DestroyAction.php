<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けのプラン物理削除処理を行う Action。
 *
 * 下書き（Draft）状態かつ受講者・履歴が未紐づきのプランのみ削除可能とする。
 */
final class DestroyAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(Plan $plan): void
    {
        DB::transaction(static function () use ($plan): void {
            // 削除判定と削除処理の競合を防ぐため対象レコードをロックして取得
            $locked = Plan::query()
                ->whereKey($plan->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 下書き以外、または利用履歴が紐づく場合は削除を拒否
            if (
                $locked->status !== PlanStatus::Draft
                || $locked->userPlanLogs()->exists()
            ) {
                throw new DomainException;
            }

            // 受講者が紐づく場合は削除を拒否
            if ($locked->users()->exists()) {
                throw new DomainException('has_users');
            }

            // 条件を満たす場合のみ物理削除を実行
            $locked->delete();
        });
    }
}
