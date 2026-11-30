<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 質問スレッドの回答編集更新処理を行う Action。
 *
 * 既存の回答に対して、回答本文を更新する。
 *
 * @param  array{
 *     body: string,
 * }  $attributes
 */
final class UpdateAction
{
    public function __invoke(QaReply $reply, array $attributes): QaReply
    {
        // 回答本文を更新して保存する
        $reply->update([
            'body' => $attributes['body'],
        ]);

        return $reply->fresh() ?? $reply;
    }
}
