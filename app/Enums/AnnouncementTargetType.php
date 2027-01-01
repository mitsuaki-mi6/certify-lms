<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 管理者お知らせの配信対象種別を表す Enum。全受講生 / 資格指定 / ユーザー指定 の 3 値。
 * 配信フォームの選択や配信履歴・詳細画面のバッジ表示に利用される。
 */
enum AnnouncementTargetType: string
{
    case AllStudents = 'all_students';
    case Certification = 'certification';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::AllStudents => '全受講生',
            self::Certification => '資格指定',
            self::User => 'ユーザー指定',
        };
    }
}
