<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;

/**
 * 質問スレッドを未解決に戻す（解決解除）Action。
 *
 * スレッドのステータスを Unresolved に更新し、解決日時 (resolved_at) を NULL に戻す。
 */
final class UnresolveAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        // ステータスを未解決に戻し、解決日時を NULL にクリアする
        $thread->update([
            'status' => QaThreadStatus::Unresolved,
            'resolved_at' => null,
        ]);

        return $thread->fresh() ?? $thread;
    }
}
