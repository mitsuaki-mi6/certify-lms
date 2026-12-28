<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人学習目標の更新処理を行う Action。
 *
 * 達成状態（achieved_at）は本 Action では変更しない。
 *
 * @param  array{
 *     title: string,
 *     target_date?: ?string,
 *     description?: ?string,
 * }  $attributes
 */
final class UpdateAction
{
    public function __invoke(EnrollmentGoal $goal, array $attributes): EnrollmentGoal
    {
        return DB::transaction(function () use ($goal, $attributes): EnrollmentGoal {
            $goal->update([
                'title' => $attributes['title'],
                'target_date' => $attributes['target_date'] ?? null,
                'description' => $attributes['description'] ?? null,
            ]);

            return $goal->refresh();
        });
    }
}
