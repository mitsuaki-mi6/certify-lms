<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * 個人学習目標（S-B-05）用 EnrollmentGoal シーダー。
 *
 * 設計思想:
 *
 * 1. **固定受講生への厚め投入**: `student@certify-lms.test` の受講登録に、
 *    未達成・達成済（achieved_at あり/なし）・期日あり/なしを混在投入し、
 *    一覧の視覚区別・並び順・達成マーク/解除・編集/削除を確認できるようにする。
 * 2. **デモ受講生への分散投入**: 他の受講生（デモ受講生）の受講登録にも目標を散らし、
 *    コーチ・管理者・他受講生からの閲覧・認可分岐を確認できるようにする。
 * 3. **再実行耐性**: 既存目標が 1 件以上ある Enrollment はスキップし、重複投入を防ぐ。
 *
 * 依存順序: UserSeeder → EnrollmentSeeder → 本 Seeder（DatabaseSeeder の末尾で呼び出し）。
 */
final class EnrollmentGoalSeeder extends Seeder
{
    public function run(): void
    {
        // 20261227 MN: 固定受講生（student@certify-lms.test）の受講登録に達成済・未達成を混在投入
        $fixedStudent = User::query()
            ->where('email', 'student@certify-lms.test')
            ->where('role', UserRole::Student->value)
            ->first();

        if ($fixedStudent !== null) {
            $enrollments = Enrollment::query()
                ->where('user_id', $fixedStudent->id)
                ->orderBy('created_at')
                ->get();

            foreach ($enrollments as $index => $enrollment) {
                $goals = $index === 0
                    ? $this->fixedStudentPrimaryGoals()
                    : $this->fixedStudentSecondaryGoals();

                $this->seedGoalsForEnrollment($enrollment, $goals);
            }
        }

        // 20261227 MN: デモ受講生にも目標を散らし、認可分岐（本人/担当コーチ/管理者/他受講生）を確認可能にする
        $demoEnrollments = Enrollment::query()
            ->whereHas('user', function ($query) use ($fixedStudent): void {
                $query->where('role', UserRole::Student->value);
                if ($fixedStudent !== null) {
                    $query->where('id', '!=', $fixedStudent->id);
                }
            })
            ->orderBy('created_at')
            ->take(4)
            ->get();

        foreach ($demoEnrollments as $index => $enrollment) {
            $this->seedGoalsForEnrollment(
                $enrollment,
                $this->demoStudentGoals($index),
            );
        }
    }

    /**
     * @param  array<int, array{
     *     title: string,
     *     description: ?string,
     *     target_date: ?string,
     *     achieved_at: ?string,
     *     created_offset_days: int
     * }>  $goals
     */
    private function seedGoalsForEnrollment(Enrollment $enrollment, array $goals): void
    {
        $exists = EnrollmentGoal::query()
            ->where('enrollment_id', $enrollment->id)
            ->exists();

        if ($exists) {
            return;
        }

        $baseTime = now();

        foreach ($goals as $goal) {
            $timestamp = $baseTime->copy()->addDays($goal['created_offset_days']);

            EnrollmentGoal::query()->create([
                'enrollment_id' => $enrollment->id,
                'title' => $goal['title'],
                'description' => $goal['description'],
                'target_date' => $goal['target_date'],
                'achieved_at' => $goal['achieved_at'],
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    /**
     * 固定受講生の主受講登録向け（未達成・達成済・期日有無・詳細有無を混在）。
     *
     * @return array<int, array{
     *     title: string,
     *     description: ?string,
     *     target_date: ?string,
     *     achieved_at: ?string,
     *     created_offset_days: int
     * }>
     */
    private function fixedStudentPrimaryGoals(): array
    {
        $today = now()->startOfDay();

        return [
            [
                'title' => '基礎テキスト第1部を完読する',
                'description' => '章末の演習問題まで通しで解いて弱点をメモする。',
                'target_date' => $today->copy()->addDays(7)->toDateString(),
                'achieved_at' => null,
                'created_offset_days' => -5,
            ],
            [
                'title' => '模擬試験第1回で70%以上を取る',
                'description' => '時間配分を意識して本番形式で受験する。',
                'target_date' => $today->copy()->addDays(14)->toDateString(),
                'achieved_at' => null,
                'created_offset_days' => -4,
            ],
            [
                'title' => '苦手分野の復習ノートをまとめる',
                'description' => null,
                'target_date' => null,
                'achieved_at' => null,
                'created_offset_days' => -3,
            ],
            [
                'title' => 'オリエンテーション資料を確認する',
                'description' => '学習スケジュールの全体像を把握した。',
                'target_date' => $today->copy()->subDays(10)->toDateString(),
                'achieved_at' => $today->copy()->subDays(8)->toDateTimeString(),
                'created_offset_days' => -12,
            ],
            [
                'title' => '開発環境と学習ツールの初期設定を完了する',
                'description' => null,
                'target_date' => null,
                'achieved_at' => $today->copy()->subDays(3)->toDateTimeString(),
                'created_offset_days' => -7,
            ],
        ];
    }

    /**
     * 固定受講生の追加受講登録向け。
     *
     * @return array<int, array{
     *     title: string,
     *     description: ?string,
     *     target_date: ?string,
     *     achieved_at: ?string,
     *     created_offset_days: int
     * }>
     */
    private function fixedStudentSecondaryGoals(): array
    {
        $today = now()->startOfDay();

        return [
            [
                'title' => 'シラバスの出題範囲を一覧化する',
                'description' => '優先度の高い分野をピックアップする。',
                'target_date' => $today->copy()->addDays(10)->toDateString(),
                'achieved_at' => null,
                'created_offset_days' => -2,
            ],
            [
                'title' => '初回面談の相談事項を整理する',
                'description' => null,
                'target_date' => $today->copy()->subDays(2)->toDateString(),
                'achieved_at' => $today->copy()->subDay()->toDateTimeString(),
                'created_offset_days' => -6,
            ],
        ];
    }

    /**
     * デモ受講生向け（閲覧・認可分岐確認用）。
     *
     * @return array<int, array{
     *     title: string,
     *     description: ?string,
     *     target_date: ?string,
     *     achieved_at: ?string,
     *     created_offset_days: int
     * }>
     */
    private function demoStudentGoals(int $index): array
    {
        $today = now()->startOfDay();
        $number = $index + 1;

        return [
            [
                'title' => "デモ受講生#{$number}の学習目標（未達成）",
                'description' => '担当コーチ・管理者の閲覧確認用データ。',
                'target_date' => $today->copy()->addDays(5 + $index)->toDateString(),
                'achieved_at' => null,
                'created_offset_days' => -2,
            ],
            [
                'title' => "デモ受講生#{$number}の学習目標（達成済）",
                'description' => null,
                'target_date' => null,
                'achieved_at' => $today->copy()->subDays(2)->toDateTimeString(),
                'created_offset_days' => -5,
            ],
        ];
    }
}
