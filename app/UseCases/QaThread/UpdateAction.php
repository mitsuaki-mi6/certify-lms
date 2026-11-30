<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問スレッドの編集更新処理を行う Action。
 *
 * 既存の質問スレッドに対して、タイトルと質問本文を更新する。
 *
 * @param  array{
 *     title: string,
 *     body: string,
 * }  $attributes
 */
final class UpdateAction
{
    public function __invoke(QaThread $thread, array $attributes): QaThread
    {
        // タイトルと質問本文を更新して保存する
        $thread->update([
            'title' => $attributes['title'],
            'body' => $attributes['body'],
        ]);

        return $thread->fresh() ?? $thread;
    }
}
