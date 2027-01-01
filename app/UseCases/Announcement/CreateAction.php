<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * 管理者お知らせの新規配信フォーム用マスタデータを取得する Action。
 *
 * 対象資格選択肢と対象受講生選択肢を返す。
 */
final class CreateAction
{
    /**
     * @return array{
     *     certifications: Collection<int, Certification>,
     *     students: Collection<int, User>,
     * }
     */
    public function __invoke(): array
    {
        $certifications = Certification::query()
            ->where('status', CertificationStatus::Published)
            ->orderBy('name')
            ->get();

        $students = User::query()
            ->where('role', UserRole::Student)
            ->where('status', UserStatus::InProgress)
            ->orderBy('name')
            ->get();

        return [
            'certifications' => $certifications,
            'students' => $students,
        ];
    }
}
