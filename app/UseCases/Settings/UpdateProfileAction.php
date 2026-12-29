<?php

declare(strict_types=1);

namespace App\UseCases\Settings;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * プロフィール情報（氏名・自己紹介・コーチの固定面談 URL）を更新する Action。
 *
 * email は更新対象外とし、meeting_url は coach ロールのみ更新する。
 *
 * @param  array{
 *     name: string,
 *     bio?: ?string,
 *     meeting_url?: ?string,
 * }  $attributes
 */
final class UpdateProfileAction
{
    /**
     * @param  array{
     *     name: string,
     *     bio?: ?string,
     *     meeting_url?: ?string,
     * }  $attributes
     */
    public function __invoke(User $user, array $attributes): User
    {
        return DB::transaction(function () use ($user, $attributes): User {
            $payload = [
                'name' => $attributes['name'],
                'bio' => $attributes['bio'] ?? null,
            ];

            if ($user->role === UserRole::Coach) {
                $payload['meeting_url'] = $attributes['meeting_url'] ?? null;
            }

            $user->forceFill($payload)->save();

            return $user;
        });
    }
}
