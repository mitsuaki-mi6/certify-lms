<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パック下書き戻しを行う Action。
 *
 * アーカイブ（Archived）状態の面談パックを下書き（Draft）へ戻す。
 */
final class UnarchiveAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, MeetingPack $plan): MeetingPack
    {
        // アーカイブ（Archived）以外からの下書き戻しは拒否する
        if ($plan->status !== MeetingPackStatus::Archived) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): MeetingPack {
            // ステータスを下書き（Draft）へ更新し、最終更新者を記録
            $plan->update([
                'status' => MeetingPackStatus::Draft,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
