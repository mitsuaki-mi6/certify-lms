<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 個人学習目標の登録処理を行う Action。
 *
 * @param  array{
 *     title: string,
 *     target_date?: ?string,
 *     description?: ?string,
 * }  $attributes
 */
final class StoreAction
{
    public function __invoke(Enrollment $enrollment, array $attributes): EnrollmentGoal
    {
        return DB::transaction(function () use ($enrollment, $attributes): EnrollmentGoal {
            return EnrollmentGoal::query()->create([
                'enrollment_id' => $enrollment->id,
                'title' => $attributes['title'],
                'target_date' => $attributes['target_date'] ?? null,
                'description' => $attributes['description'] ?? null,
            ]);
        });
    }
}
