<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドの新規作成処理を行う Action。
 *
 * 投稿ユーザーと入力データ（資格ID・タイトル・質問本文）から、未解決状態の質問スレッドを作成する。
 *
 * @param  array{
 *     certification_id: string,
 *     title: string,
 *     body: string,
 * }  $attributes
 */
final class StoreAction
{
    public function __invoke(User $user, array $attributes): QaThread
    {
        // 新規スレッドを未解決（Unresolved）状態で作成する
        return QaThread::query()->create([
            'certification_id' => $attributes['certification_id'],
            'user_id' => $user->id,
            'title' => $attributes['title'],
            'body' => $attributes['body'],
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);
    }
}
