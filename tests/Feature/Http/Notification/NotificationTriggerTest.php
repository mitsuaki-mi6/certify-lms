<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\MeetingQuotaTransaction;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\ChatMessageReceivedNotification;
use App\Notifications\MeetingCanceledNotification;
use App\Notifications\MeetingReservedNotification;
use App\Notifications\QaReplyReceivedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 業務イベント連携時の通知発火・メール送信を検証する Feature テスト。
 */
class NotificationTriggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_チャット送信時に相手方へチャット新着通知＋メール送信(): void
    {
        // Arrange: 通知・メール Fake とチャットルーム・参加者を作成
        Notification::fake();
        Mail::fake();

        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'meeting_url' => 'https://example.com/meeting',
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);
        $room = ChatRoom::factory()->create(['enrollment_id' => $enrollment->id]);

        ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $student->id]);
        ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $coach->id]);

        // Act: 受講生がチャットメッセージを送信
        $response = $this->actingAs($student)->post(route('chat.storeMessage', $room), [
            'body' => '質問があります。確認お願いします。',
        ]);

        // Assert: コーチのみに database/mail 通知され、送信者本人には送られないことを確認
        $response->assertRedirect(route('chat.show', $room));
        Notification::assertSentTo(
            $coach,
            ChatMessageReceivedNotification::class,
            function (ChatMessageReceivedNotification $notification, array $channels) use ($coach): bool {
                $data = $notification->toArray($coach);

                return $channels === ['database', 'mail']
                    && ($data['notification_type'] ?? null) === 'chat_message_received';
            }
        );
        Notification::assertNotSentTo($student, ChatMessageReceivedNotification::class);
    }

    public function test_q_a回答時に相手方へ_q_a回答通知＋メール送信(): void
    {
        // Arrange: 通知・メール Fake と質問スレッドを作成
        Notification::fake();
        Mail::fake();

        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);
        $replier = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'meeting_url' => 'https://example.com/meeting',
        ]);
        $certification = $this->createCertificationWithCoach($replier);
        $thread = QaThread::create([
            'user_id' => $author->id,
            'certification_id' => $certification->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: コーチが回答を投稿
        $response = $this->actingAs($replier)->post(route('qa-board.replies.store', $thread), [
            'body' => 'こちらの内容で回答します。',
        ]);

        // Assert: 質問投稿者のみに database/mail 通知され、回答者本人には送られないことを確認
        $response->assertStatus(302);
        Notification::assertSentTo(
            $author,
            QaReplyReceivedNotification::class,
            function (QaReplyReceivedNotification $notification, array $channels) use ($author): bool {
                $data = $notification->toArray($author);

                return $channels === ['database', 'mail']
                    && ($data['notification_type'] ?? null) === 'qa_reply_received';
            }
        );
        Notification::assertNotSentTo($replier, QaReplyReceivedNotification::class);
    }

    public function test_面談予約時に担当コーチへ面談予約通知＋メール送信(): void
    {
        // Arrange: 通知・メール Fake と面談枠・受講登録を作成
        Notification::fake();
        Mail::fake();

        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'meeting_url' => 'https://example.com/meeting',
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'max_meetings' => 3,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);
        $scheduledAt = Carbon::now()->addDays(2)->setTime(10, 0, 0);

        CoachAvailability::factory()->create([
            'coach_id' => $coach->id,
            'day_of_week' => $scheduledAt->dayOfWeek,
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);

        // Act: 受講生が面談を予約
        $response = $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $scheduledAt->toDateTimeString(),
            'topic' => '学習計画の相談',
        ]);

        // Assert: 担当コーチのみに database/mail 通知され、予約した受講生には送られないことを確認
        $response->assertStatus(302);
        Notification::assertSentTo(
            $coach,
            MeetingReservedNotification::class,
            function (MeetingReservedNotification $notification, array $channels) use ($coach): bool {
                $data = $notification->toArray($coach);

                return $channels === ['database', 'mail']
                    && ($data['notification_type'] ?? null) === 'meeting_reserved';
            }
        );
        Notification::assertNotSentTo($student, MeetingReservedNotification::class);
    }

    public function test_コーチキャンセル時に受講生へキャンセル通知＋メール送信(): void
    {
        // Arrange: 通知・メール Fake と予約済み面談を作成
        Notification::fake();
        Mail::fake();

        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'meeting_url' => 'https://example.com/meeting',
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);
        $meeting = Meeting::factory()->create([
            'enrollment_id' => $enrollment->id,
            'coach_id' => $coach->id,
            'student_id' => $student->id,
            'scheduled_at' => Carbon::now()->addDays(2)->setTime(14, 0, 0),
            'status' => MeetingStatus::Reserved,
            'topic' => '面談テスト',
        ]);
        MeetingQuotaTransaction::factory()->create([
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
        ]);

        // Act: コーチが面談をキャンセル
        $response = $this->actingAs($coach)->post(route('meetings.cancel', $meeting));

        // Assert: 受講生のみに database/mail 通知され、コーチ本人には送られないことを確認
        $response->assertRedirect(route('meetings.show', $meeting));
        Notification::assertSentTo(
            $student,
            MeetingCanceledNotification::class,
            function (MeetingCanceledNotification $notification, array $channels) use ($student): bool {
                $data = $notification->toArray($student);

                return $channels === ['database', 'mail']
                    && ($data['notification_type'] ?? null) === 'meeting_canceled';
            }
        );
        Notification::assertNotSentTo($coach, MeetingCanceledNotification::class);
    }

    public function test_受講生キャンセル時にコーチへキャンセル通知＋メール送信(): void
    {
        // Arrange: 通知・メール Fake と予約済み面談を作成
        Notification::fake();
        Mail::fake();

        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
            'meeting_url' => 'https://example.com/meeting',
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);
        $certification = $this->createCertificationWithCoach($coach);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);
        $meeting = Meeting::factory()->create([
            'enrollment_id' => $enrollment->id,
            'coach_id' => $coach->id,
            'student_id' => $student->id,
            'scheduled_at' => Carbon::now()->addDays(2)->setTime(15, 0, 0),
            'status' => MeetingStatus::Reserved,
            'topic' => '面談テスト2',
        ]);
        MeetingQuotaTransaction::factory()->create([
            'user_id' => $student->id,
            'related_meeting_id' => $meeting->id,
        ]);

        // Act: 受講生が面談をキャンセル
        $response = $this->actingAs($student)->post(route('meetings.cancel', $meeting));

        // Assert: コーチのみに database/mail 通知され、受講生本人には送られないことを確認
        $response->assertRedirect(route('meetings.show', $meeting));
        Notification::assertSentTo(
            $coach,
            MeetingCanceledNotification::class,
            function (MeetingCanceledNotification $notification, array $channels) use ($coach): bool {
                $data = $notification->toArray($coach);

                return $channels === ['database', 'mail']
                    && ($data['notification_type'] ?? null) === 'meeting_canceled';
            }
        );
        Notification::assertNotSentTo($student, MeetingCanceledNotification::class);
    }

    public function test_退会済み・修了済み・招待中・adminには通知・メール未送信(): void
    {
        // Arrange: 除外対象ステータス・ロールのユーザーとチャットルームを作成
        Notification::fake();
        Mail::fake();

        $sender = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);
        $withdrawn = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::Withdrawn,
            'profile_setup_completed' => true,
        ]);
        $graduated = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::Graduated,
            'profile_setup_completed' => true,
        ]);
        $invited = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::Invited,
            'profile_setup_completed' => false,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
            'profile_setup_completed' => true,
        ]);

        $certification = $this->createCertificationWithCoach($withdrawn);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $sender->id,
            'certification_id' => $certification->id,
            'status' => EnrollmentStatus::Learning,
        ]);
        $room = ChatRoom::factory()->create(['enrollment_id' => $enrollment->id]);

        foreach ([$sender, $withdrawn, $graduated, $invited, $admin] as $member) {
            ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $member->id]);
        }

        // Act: 送信者がメッセージを投稿
        $response = $this->actingAs($sender)->post(route('chat.storeMessage', $room), [
            'body' => '除外対象テスト',
        ]);

        // Assert: 対象外ユーザー・送信者本人に通知されないことを確認
        $response->assertRedirect(route('chat.show', $room));
        Notification::assertNotSentTo($withdrawn, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($graduated, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($invited, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($admin, ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($sender, ChatMessageReceivedNotification::class);
    }

    // 公開中資格を作成し、担当コーチ割当レコードを紐づけるヘルパー
    private function createCertificationWithCoach(User $coach): Certification
    {
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $certification;
    }
}
