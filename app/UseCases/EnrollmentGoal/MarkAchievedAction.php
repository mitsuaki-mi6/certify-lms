<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人学習目標を達成済にする Action。
 *
 * achieved_at に現在日時を記録する（再達成時も同様）。
 */
final class MarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        return DB::transaction(function () use ($goal): EnrollmentGoal {
            $goal->update([
                'achieved_at' => now(),
            ]);

            return $goal->refresh();
        });
    }
}
