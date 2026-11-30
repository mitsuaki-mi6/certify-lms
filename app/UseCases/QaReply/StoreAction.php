<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドへの回答投稿処理を行う Action。
 *
 * 対象スレッドと投稿ユーザー、回答本文から新しい回答レコードを作成する。
 *
 * @param  array{
 *     body: string,
 * }  $attributes
 */
final class StoreAction
{
    public function __invoke(QaThread $thread, User $user, array $attributes): QaReply
    {
        // 対象スレッドに紐づく回答レコードを作成する
        return QaReply::query()->create([
            'qa_thread_id' => $thread->id,
            'user_id' => $user->id,
            'body' => $attributes['body'],
        ]);
    }
}
