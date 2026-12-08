<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 管理者用の回答削除処理を行う Action。
 *
 * 管理者は任意の回答を削除できるため、指定された回答レコードを物理削除する。
 */
final class AdminDestroyReplyAction
{
    public function __invoke(QaReply $reply): void
    {
        // 指定された回答レコードを物理削除する
        $reply->delete();
    }
}
