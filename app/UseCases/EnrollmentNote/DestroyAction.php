<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Support\Facades\DB;

/**
 * 受講生メモを物理削除する Action。
 *
 * SoftDeletes は使用せず、対象レコードを完全に削除する。
 */
final class DestroyAction
{
    public function __invoke(EnrollmentNote $note): void
    {
        DB::transaction(function () use ($note): void {
            // 物理削除を実行する
            $note->delete();
        });
    }
}
