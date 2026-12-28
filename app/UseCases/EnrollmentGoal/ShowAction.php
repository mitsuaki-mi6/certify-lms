<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人学習目標の編集画面用データを取得する Action。
 */
final class ShowAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        $goal->loadMissing('enrollment');

        return $goal;
    }
}
