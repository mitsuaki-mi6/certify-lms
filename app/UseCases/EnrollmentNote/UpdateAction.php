<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\EnrollmentNote;
use Illuminate\Support\Facades\DB;

/**
 * 既存の受講生メモを更新する Action。
 *
 * メモ本文のみを更新。
 */
final class UpdateAction
{
    public function __invoke(EnrollmentNote $note, string $body): EnrollmentNote
    {
        return DB::transaction(function () use ($note, $body): EnrollmentNote {
            // メモ本文を更新して最新状態を返す
            $note->update([
                'body' => $body,
            ]);

            return $note->refresh();
        });
    }
}
