<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;

/**
 * EnrollmentGoal リソースに対する認可ポリシー。
 *
 * - create: 受講生本人(紐づく Enrollment の所有者)のみ
 * - update / delete / markAchieved / unmarkAchieved: 受講生本人(紐づく Enrollment の所有者)のみ
 * - coach / admin / 他受講生は操作系すべて不可(閲覧は EnrollmentPolicy 側で制御)
 */
class EnrollmentGoalPolicy
{
    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->isStudentOwner($user, $enrollment);
    }

    public function update(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isGoalOwner($user, $goal);
    }

    public function delete(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isGoalOwner($user, $goal);
    }

    public function markAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isGoalOwner($user, $goal);
    }

    public function unmarkAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isGoalOwner($user, $goal);
    }

    private function isGoalOwner(User $user, EnrollmentGoal $goal): bool
    {
        $goal->loadMissing('enrollment');

        if ($goal->enrollment === null) {
            return false;
        }

        return $this->isStudentOwner($user, $goal->enrollment);
    }

    private function isStudentOwner(User $user, Enrollment $enrollment): bool
    {
        return $user->role === UserRole::Student
            && $enrollment->user_id === $user->id;
    }
}
