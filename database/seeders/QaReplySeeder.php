<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 質問掲示板回答（QaReply）の開発用シーダー。
 *
 * **設計思想（スレッド種別ごとの回答パターン網羅）**:
 *
 * 1. **回答あり・解決済みスレッド（1 件）**: 対象資格の担当コーチ
 *    （`certification_coach_assignments` に紐づくコーチ）の回答のみを登録する。
 *
 * 2. **回答あり・未解決スレッド（1 件）**: コーチ太郎（`coach@certify-lms.test`）、
 *    コーチ花子（`coach2@certify-lms.test`）、および受講生（`student`）のコメントを
 *    合計 22 件登録する（スレッド詳細での回答一覧・ページネーション等の確認用）。
 *
 * 3. **並び順の検証**: スレッド詳細の回答一覧が時系列順（`created_at` 昇順）に並ぶことを
 *    確認できるよう、各回答の日時を数時間ずつずらして登録する。
 *
 * 依存順序: UserSeeder → CertificationSeeder → EnrollmentSeeder → QaThreadSeeder → 本 Seeder。
 */
final class QaReplySeeder extends Seeder
{
    public function run(): void
    {
        $student = User::query()->where('email', 'student@certify-lms.test')->first();

        $baseQuery = QaThread::query()
            ->when($student !== null, fn($q) => $q->where('user_id', $student->id))
            ->orderBy('created_at')
            ->orderBy('id');

        $resolvedThread = (clone $baseQuery)
            ->where('status', QaThreadStatus::Resolved->value)
            ->where('title', 'like', '【解決済・回答あり】%')
            ->first()
            ?? (clone $baseQuery)->where('status', QaThreadStatus::Resolved->value)->first();

        $unresolvedThread = (clone $baseQuery)
            ->where('status', QaThreadStatus::Unresolved->value)
            ->where('title', 'like', '【未解決・回答あり】%')
            ->first()
            ?? (clone $baseQuery)->where('status', QaThreadStatus::Unresolved->value)->first();

        if ($resolvedThread === null || $unresolvedThread === null) {
            $this->command?->warn('QaReplySeeder: 対象となる質問スレッドが見つかりません。先に QaThreadSeeder を実行してください。');

            return;
        }

        $this->seedRepliesForResolvedThread($resolvedThread);
        $this->seedRepliesForUnresolvedThread($unresolvedThread);
    }

    /**
     * 回答あり・解決済みスレッド（1件）に、対象資格の担当コーチの回答のみを登録する。
     */
    private function seedRepliesForResolvedThread(QaThread $thread): void
    {
        $assignedCoaches = $this->resolveAssignedCoaches($thread->certification_id);
        if ($assignedCoaches->isEmpty()) {
            $this->command?->warn('QaReplySeeder: 対象資格の担当コーチが見つかりません。フォールバックとしてコーチユーザーを使用します。');
            $assignedCoaches = User::query()->where('role', UserRole::Coach->value)->get();
        }

        if ($assignedCoaches->isEmpty()) {
            return;
        }

        $baseTime = $thread->created_at?->copy()->addMinutes(30) ?? now()->subDays(4);

        foreach ($assignedCoaches->values() as $index => $coach) {
            $repliedAt = $baseTime->copy()->addHours($index * 2);

            QaReply::query()->create([
                'qa_thread_id' => $thread->id,
                'user_id' => $coach->id,
                'body' => sprintf(
                    "担当コーチ（%s）からの回答です。\nご質問の論点について整理しました。まずは過去問や練習問題で該当パターンを解いてみてください。解決済みとしてクローズします。",
                    $coach->name,
                ),
                'created_at' => $repliedAt,
                'updated_at' => $repliedAt,
            ]);
        }
    }

    /**
     * 回答あり・未解決スレッド（1件）に、コーチ太郎・コーチ花子・受講生のコメントを合計22件登録する。
     */
    private function seedRepliesForUnresolvedThread(QaThread $thread): void
    {
        $coachTaro = User::query()->where('email', 'coach@certify-lms.test')->first();
        $coachHanako = User::query()->where('email', 'coach2@certify-lms.test')->first();

        $students = User::query()
            ->where('role', UserRole::Student->value)
            ->orderBy('created_at')
            ->get();

        $coaches = collect([$coachTaro, $coachHanako])->filter();
        if ($coaches->isEmpty()) {
            $coaches = User::query()->where('role', UserRole::Coach->value)->get();
        }

        if ($coaches->isEmpty() || $students->isEmpty()) {
            $this->command?->warn('QaReplySeeder: コーチまたは受講生ユーザーが見つかりません。先に UserSeeder を実行してください。');

            return;
        }

        $totalReplies = 22;
        $baseTime = $thread->created_at?->copy()->addMinutes(20) ?? now()->subDays(4);

        for ($i = 0; $i < $totalReplies; $i++) {
            $repliedAt = $baseTime->copy()->addHours($i * 2);

            // コーチ太郎・コーチ花子・受講生を循環させて合計22件にする
            if ($i % 3 === 0 && $coachTaro !== null) {
                $author = $coachTaro;
                $roleLabel = 'コーチ太郎';
            } elseif ($i % 3 === 1 && $coachHanako !== null) {
                $author = $coachHanako;
                $roleLabel = 'コーチ花子';
            } else {
                $author = $students[$i % $students->count()];
                $roleLabel = '受講生（' . $author->name . '）';
            }

            QaReply::query()->create([
                'qa_thread_id' => $thread->id,
                'user_id' => $author->id,
                'body' => sprintf(
                    "[#%02d] %s からのコメントです。\nスレッド詳細画面での時系列ソート（created_at 昇順）と回答一覧表示を確認するためのテストデータです。",
                    $i + 1,
                    $roleLabel,
                ),
                'created_at' => $repliedAt,
                'updated_at' => $repliedAt,
            ]);
        }
    }

    /**
     * certification_coach_assignments に紐づく担当コーチを取得する。
     *
     * @return Collection<int, User>
     */
    private function resolveAssignedCoaches(string $certificationId): Collection
    {
        if (! Schema::hasTable('certification_coach_assignments')) {
            return collect();
        }

        $coachIds = DB::table('certification_coach_assignments')
            ->where('certification_id', $certificationId)
            ->whereNull('unassigned_at')
            ->pluck('user_id')
            ->unique()
            ->values();

        if ($coachIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $coachIds)
            ->orderBy('created_at')
            ->get();
    }
}
