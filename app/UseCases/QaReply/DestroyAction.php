<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 質問スレッドの回答削除処理を行う Action。
 *
 * 指定された回答レコードを物理削除する。
 */
final class DestroyAction
{
    public function __invoke(QaReply $reply): void
    {
        // 回答レコードを物理削除する
        $reply->delete();
    }
}
