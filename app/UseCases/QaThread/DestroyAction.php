<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;
use DomainException;

/**
 * 質問スレッドの削除処理を行う Action。
 *
 * 回答が存在する場合は削除せず例外を投げる。回答がゼロ件の場合のみスレッドを削除する。
 */
final class DestroyAction
{
    public function __invoke(QaThread $thread): void
    {
        // 回答が存在する場合は削除せずエラー処理へつなげるため例外を投げる
        if ($thread->replies()->exists()) {
            throw new DomainException('回答が存在する質問スレッドは削除できません。');
        }

        // 回答ゼロ件の質問スレッドを削除する
        $thread->delete();
    }
}
