<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;

/**
 * 質問スレッドを解決済みに切り替える Action。
 *
 * スレッドのステータスを Resolved に更新し、解決日時 (resolved_at) を設定する。
 */
final class ResolveAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        // ステータスを解決済みにし、解決日時を記録する
        $thread->update([
            'status' => QaThreadStatus::Resolved,
            'resolved_at' => now(),
        ]);

        return $thread->fresh() ?? $thread;
    }
}
