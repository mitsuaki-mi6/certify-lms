<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * 質問掲示板スレッド（QaThread）の開発用シーダー。
 *
 * **設計思想（状態網羅 + 固定アカウント・受講中資格）**:
 *
 * 1. **投稿者と対象資格**: 受講生花子（`student@certify-lms.test` / `status=in_progress`）が
 *    受講中（`learning`）の公開済資格を対象に、合計 22 件の質問スレッドを作成する。
 *    （20 件/ページのページネーション 2 ページ分 + 資格・解決状態フィルタの検証用）
 *
 * 2. **回答有無・解決ステータスの内訳（計 22 件）**:
 *    - 回答あり・解決済み（`resolved` / `resolved_at` 設定）：1 件
 *    - 回答あり・未解決（`unresolved` / `resolved_at = null`）：1 件
 *    - 回答なし：20 件（未解決・解決済みを混在させ、回答 0 件のみスレッド削除可の条件を確認可能にする）
 *
 * 3. **並び順の検証**: 新着順（`created_at` 降順）の表示を確認できるよう、各スレッドの
 *    日時を数時間ずつずらして登録する。
 *
 * 依存順序: UserSeeder → CertificationSeeder → EnrollmentSeeder → 本 Seeder（→ QaReplySeeder）。
 */

final class QaThreadSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::query()->where('email', 'student@certify-lms.test')->first();
        if ($student === null) {
            $this->command?->warn('QaThreadSeeder: student@certify-lms.test が見つかりません。先に UserSeeder を実行してください。');

            return;
        }

        $learningCertifications = $this->resolveLearningPublishedCertifications($student);
        if ($learningCertifications->isEmpty()) {
            $this->command?->warn('QaThreadSeeder: 受講中（learning）の公開済資格が見つかりません。先に CertificationSeeder / EnrollmentSeeder を実行してください。');

            return;
        }

        // 受講中資格の数が少ない場合は、ループで回しても同じ資格が繰り返し使用される
        // 合計22件作成する（0件目: 回答あり・解決済、1件目: 回答あり・未解決、2〜21件目: 回答なし20件）
        $totalThreads = 22;
        $baseTime = now()->subDays(5);

        for ($i = 0; $i < $totalThreads; $i++) {
            $certification = $learningCertifications[$i % $learningCertifications->count()];

            // 新着順（created_at 降順）を確認しやすいよう、インデックスが進むほど新しい日時にする
            $createdAt = $baseTime->copy()->addHours($i * 3);

            [$status, $resolvedAt, $titlePrefix] = match (true) {
                $i === 0 => [
                    QaThreadStatus::Resolved,
                    $createdAt->copy()->addHours(2),
                    '【解決済・回答あり】',
                ],
                $i === 1 => [
                    QaThreadStatus::Unresolved,
                    null,
                    '【未解決・回答あり】',
                ],
                $i % 3 === 0 => [
                    QaThreadStatus::Resolved,
                    $createdAt->copy()->addHours(1),
                    '【解決済・回答0件】',
                ],
                default => [
                    QaThreadStatus::Unresolved,
                    null,
                    '【未解決・回答0件】',
                ],
            };

            QaThread::query()->create([
                'certification_id' => $certification->id,
                'user_id' => $student->id,
                'title' => sprintf('%s%s 学習のポイントについての質問 #%02d', $titlePrefix, $certification->name, $i + 1),
                'body' => sprintf(
                    "%s に関する質問です（テストケース #%02d）。\nテキストの該当箇所を読みましたが、実務や試験問題での適用条件について確認したいです。\nキーワード検索やフィルタ確認用のダミー本文です。",
                    $certification->name,
                    $i + 1,
                ),
                'status' => $status->value,
                'resolved_at' => $resolvedAt,
                'created_at' => $createdAt,
                'updated_at' => $resolvedAt ?? $createdAt,
            ]);
        }
    }

    /**
     * 固定受講生が受講中（learning）の公開済資格を取得する。
     *
     * @return Collection<int, Certification>
     */
    private function resolveLearningPublishedCertifications(User $student): Collection
    {
        $certificationIds = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('status', EnrollmentStatus::Learning->value)
            ->orderBy('created_at')
            ->pluck('certification_id')
            ->unique()
            ->values();

        if ($certificationIds->isEmpty()) {
            return collect();
        }

        return Certification::query()
            ->whereIn('id', $certificationIds)
            ->where('status', CertificationStatus::Published->value)
            ->orderBy('created_at')
            ->get();
    }
}
