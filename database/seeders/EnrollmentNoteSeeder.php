<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 受講生メモ（enrollment_notes）のデモデータ投入シーダー。
 *
 * EnrollmentSeeder の後に実行し、以下を網羅する：
 * - 複数受講生・複数資格・複数コーチ（coach / coach2 / admin）へのメモ投入
 * - 同一受講登録内での「自メモ / 他コーチメモ / 管理者メモ」混在
 * - コーチの担当資格・担当外資格の双方、および受講生本人の受講登録へのメモ投入
 */
class EnrollmentNoteSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@certify-lms.test')->first();
        $coach1 = User::query()->where('email', 'coach@certify-lms.test')->first();
        $coach2 = User::query()->where('email', 'coach2@certify-lms.test')->first();
        $student = User::query()->where('email', 'student@certify-lms.test')->first();

        if ($admin === null || $coach1 === null || $coach2 === null) {
            return;
        }

        $enrollments = Enrollment::query()
            ->with('certification.coaches')
            ->orderBy('created_at')
            ->get();

        if ($enrollments->isEmpty()) {
            return;
        }

        // coach1 の担当資格・担当外資格の受講登録を抽出
        $coach1AssignedEnrollments = $enrollments->filter(
            fn (Enrollment $enrollment): bool => $enrollment->certification?->coaches->contains('id', $coach1->id) ?? false
        )->values();

        $coach1UnassignedEnrollments = $enrollments->filter(
            fn (Enrollment $enrollment): bool => ! ($enrollment->certification?->coaches->contains('id', $coach1->id) ?? false)
        )->values();

        // 受講生本人の受講登録（なければ別受講生で代替）
        $studentEnrollments = $student !== null
            ? $enrollments->where('user_id', $student->id)->values()
            : collect();

        $notes = [];
        $baseTime = Carbon::now()->subDays(7);

        // 1. coach1 担当資格の受講登録（複数件に自メモ・coach2メモ・adminメモを混在）
        foreach ($coach1AssignedEnrollments->take(2) as $index => $enrollment) {
            $notes[] = [
                'id' => (string) Str::ulid(),
                'enrollment_id' => $enrollment->id,
                'author_id' => $coach1->id,
                'body' => sprintf('【coach担当/自メモ#%d】面談外観察：直近の学習ペースは良好。', $index + 1),
                'created_at' => $baseTime->copy()->addHours($index * 6 + 1),
                'updated_at' => $baseTime->copy()->addHours($index * 6 + 1),
            ];

            $notes[] = [
                'id' => (string) Str::ulid(),
                'enrollment_id' => $enrollment->id,
                'author_id' => $coach2->id,
                'body' => sprintf('【coach担当/他コーチメモ#%d】申し送り：演習問題の復習状況を確認してください。', $index + 1),
                'created_at' => $baseTime->copy()->addHours($index * 6 + 2),
                'updated_at' => $baseTime->copy()->addHours($index * 6 + 2),
            ];

            $notes[] = [
                'id' => (string) Str::ulid(),
                'enrollment_id' => $enrollment->id,
                'author_id' => $admin->id,
                'body' => sprintf('【coach担当/管理者メモ#%d】運営確認：担当引き継ぎ時の確認事項あり。', $index + 1),
                'created_at' => $baseTime->copy()->addHours($index * 6 + 3),
                'updated_at' => $baseTime->copy()->addHours($index * 6 + 3),
            ];
        }

        // 2. coach1 担当外資格の受講登録（coach1 からは閲覧・操作不可、coach2 / admin 確認用）
        foreach ($coach1UnassignedEnrollments->take(2) as $index => $enrollment) {
            $notes[] = [
                'id' => (string) Str::ulid(),
                'enrollment_id' => $enrollment->id,
                'author_id' => $coach2->id,
                'body' => sprintf('【coach1担当外/coach2メモ#%d】担当外資格の観察記録。', $index + 1),
                'created_at' => $baseTime->copy()->addDays(2)->addHours($index * 4),
                'updated_at' => $baseTime->copy()->addDays(2)->addHours($index * 4),
            ];

            $notes[] = [
                'id' => (string) Str::ulid(),
                'enrollment_id' => $enrollment->id,
                'author_id' => $admin->id,
                'body' => sprintf('【coach1担当外/管理者メモ#%d】越境管理確認用メモ。', $index + 1),
                'created_at' => $baseTime->copy()->addDays(2)->addHours($index * 4 + 1),
                'updated_at' => $baseTime->copy()->addDays(2)->addHours($index * 4 + 1),
            ];
        }

        // 3. 受講生本人の受講登録にもメモを投入（student ログイン時に非表示であることを確認）
        foreach ($studentEnrollments->take(2) as $index => $enrollment) {
            $author = $enrollment->certification?->coaches->first() ?? $admin;

            if ($author->role === UserRole::Student) {
                $author = $admin;
            }

            $alreadyIncluded = collect($notes)->contains(
                fn (array $note): bool => $note['enrollment_id'] === $enrollment->id && $note['author_id'] === $author->id
            );

            if (! $alreadyIncluded) {
                $notes[] = [
                    'id' => (string) Str::ulid(),
                    'enrollment_id' => $enrollment->id,
                    'author_id' => $author->id,
                    'body' => sprintf('【受講生本人Enrollment確認用#%d】受講生画面に表示されないこと。', $index + 1),
                    'created_at' => $baseTime->copy()->addDays(4)->addHours($index),
                    'updated_at' => $baseTime->copy()->addDays(4)->addHours($index),
                ];
            }
        }

        foreach ($notes as $note) {
            EnrollmentNote::query()->firstOrCreate(
                [
                    'enrollment_id' => $note['enrollment_id'],
                    'author_id' => $note['author_id'],
                    'body' => $note['body'],
                ],
                [
                    'id' => $note['id'],
                    'created_at' => $note['created_at'],
                    'updated_at' => $note['updated_at'],
                ]
            );
        }
    }
}
