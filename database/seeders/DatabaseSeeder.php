<?php

declare(strict_types=1);

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            PlanSeeder::class,
            UserLifecycleSeeder::class,
            MeetingPackSeeder::class,
            CertificationCategorySeeder::class,
            CertificationSeeder::class,
            InvitationSeeder::class,
            EnrollmentSeeder::class,
            MentoringSeeder::class,
            ContentSeeder::class,
            LearningSeeder::class,
            QuizAnsweringSeeder::class,
            MockExamSeeder::class,
            ChatSeeder::class,
            CertificateSeeder::class,
            QaThreadSeeder::class,  // 20261130 追加  MN
            QaReplySeeder::class,  // 20261130 追加  MN
            NotificationSeeder::class,  // 20261225 追加  MN
            EnrollmentGoalSeeder::class,  // 20261227 追加  MN
            EnrollmentNoteSeeder::class,  // 20261230 追加  MN
            AnnouncementSeeder::class,  // 20261231 追加  MN
        ]);
    }
}
