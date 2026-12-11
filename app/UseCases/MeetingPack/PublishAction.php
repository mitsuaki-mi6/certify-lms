<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パック公開を行う Action。
 *
 * 下書き（Draft）状態の面談パックを公開中（Published）へ遷移させる。
 */
final class PublishAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(User $actor, MeetingPack $plan): MeetingPack
    {
        // 下書き（Draft）以外からの公開遷移は拒否する
        if ($plan->status !== MeetingPackStatus::Draft) {
            throw new DomainException;
        }

        return DB::transaction(static function () use ($actor, $plan): MeetingPack {
            // ステータスを公開中（Published）へ更新し、最終更新者を記録
            $plan->update([
                'status' => MeetingPackStatus::Published,
                'updated_by_user_id' => $actor->getKey(),
            ]);

            return $plan->refresh();
        });
    }
}
