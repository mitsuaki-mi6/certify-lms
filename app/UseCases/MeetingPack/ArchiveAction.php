<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パックアーカイブを行う Action。
 *
 * 公開中（Published）状態の面談パックをアーカイブ（Archived）へ遷移させる。
 */
final class ArchiveAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, MeetingPack $plan): MeetingPack
    {
        // 公開中（Published）以外からのアーカイブ遷移は拒否する
        if ($plan->status !== MeetingPackStatus::Published) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): MeetingPack {
            // ステータスをアーカイブ（Archived）へ更新し、最終更新者を記録
            $plan->update([
                'status' => MeetingPackStatus::Archived,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
