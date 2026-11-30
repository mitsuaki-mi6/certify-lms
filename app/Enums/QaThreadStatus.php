<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 質問スレッドの解決ステータスを表す Enum。解決済 / 未解決 の 2 値。
 * 質問掲示板のフィルタの選択として利用される。
 */
enum QaThreadStatus: string
{
    case Resolved = 'resolved';
    case Unresolved = 'unresolved';

    public function label(): string
    {
        return match ($this) {
            self::Resolved => '解決済',
            self::Unresolved => '未解決',
        };
    }
}
