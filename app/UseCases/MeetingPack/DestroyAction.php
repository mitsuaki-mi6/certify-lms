<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * 管理者向けの面談パック削除を行う Action。
 *
 * 公開中（Published）以外の面談パックを物理削除する。
 */
final class DestroyAction
{
    /**
     * @throws DomainException
     */
    public function __invoke(MeetingPack $plan): void
    {
        if ($plan->status === MeetingPackStatus::Published) {
            throw new DomainException;
        }

        DB::transaction(static function () use ($plan): void {
            $plan->delete();
        });
    }
}
