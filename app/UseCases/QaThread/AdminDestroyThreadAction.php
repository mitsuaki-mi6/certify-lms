<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;
use Illuminate\Support\Facades\DB;

/**
 * 管理者用の質問スレッド削除処理を行う Action。
 *
 * 管理者は回答の有無にかかわらず任意のスレッドを削除できるため、
 * 紐づく回答が存在する場合は先に削除してからスレッド本体を削除する。
 */
final class AdminDestroyThreadAction
{
    public function __invoke(QaThread $thread): void
    {
        // 回答とスレッド本体の削除をトランザクションでまとめて実行する
        DB::transaction(function () use ($thread): void {
            // 外部キー制約を避けるため、紐づく回答を先に削除する
            $thread->replies()->delete();

            // 質問スレッド本体を削除する
            $thread->delete();
        });
    }
}
