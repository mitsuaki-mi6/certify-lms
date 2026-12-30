<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 受講登録に対する業務メモを新規登録する Action。
 *
 * 作成者（author_id）は操作ユーザーを固定し、入力済みのメモ本文を保存する。
 */
final class StoreAction
{
    public function __invoke(Enrollment $enrollment, User $author, string $body): EnrollmentNote
    {
        return DB::transaction(function () use ($enrollment, $author, $body): EnrollmentNote {
            // 受講登録と作成者を紐づけてメモを登録する
            return EnrollmentNote::query()->create([
                'enrollment_id' => $enrollment->id,
                'author_id' => $author->id,
                'body' => $body,
            ]);
        });
    }
}
