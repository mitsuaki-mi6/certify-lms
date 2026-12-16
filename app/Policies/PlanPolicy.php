<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Plan;
use App\Models\User;

/**
 * プランマスタ管理の認可ルール。
 * 管理者（admin）のみ操作可能。
 */
class PlanPolicy
{
    // プラン一覧表示
    public function viewAny(User $auth): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プラン詳細表示
    public function view(User $auth, Plan $plan): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プラン新規作成
    public function create(User $auth): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プラン更新
    public function update(User $auth, Plan $plan): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プラン削除
    public function delete(User $auth, Plan $plan): bool
    {
        if ($auth->status !== UserStatus::InProgress || $auth->role !== UserRole::Admin) {
            return false;
        }

        if ($plan->status !== PlanStatus::Draft) {
            return false;
        }

        $hasUsers = $plan->users()->exists();
        $hasLogs = $plan->userPlanLogs()->exists();

        return ! $hasUsers && ! $hasLogs;
    }

    // プラン公開
    public function publish(User $auth, Plan $plan): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プランアーカイブ
    public function archive(User $auth, Plan $plan): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }

    // プランアーカイブ解除
    public function unarchive(User $auth, Plan $plan): bool
    {
        return $auth->status === UserStatus::InProgress
            && $auth->role === UserRole::Admin;
    }
}
