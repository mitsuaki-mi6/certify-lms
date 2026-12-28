<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人学習目標の達成を解除する Action。
 *
 * achieved_at を NULL に更新する。
 */
final class UnmarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        return DB::transaction(function () use ($goal): EnrollmentGoal {
            $goal->update([
                'achieved_at' => null,
            ]);

            return $goal->refresh();
        });
    }
}
