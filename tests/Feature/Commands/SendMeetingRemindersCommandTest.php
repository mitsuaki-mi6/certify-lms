<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Console\Commands\Mentoring\SendMeetingRemindersCommand;
use App\Console\Kernel;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * 面談リマインダー送信コマンド（notifications:send-meeting-reminders）および
 * スケジュール登録（Kernel.php）の機能テスト。
 */
class SendMeetingRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // テスト終了時に固定時刻を解除して他テストへの影響を防ぐ
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_window未指定でコマンドを実行すると失敗して通知が作られない(): void
    {
        // Arrange: 通知のフェイクを設定
        Notification::fake();

        // Act: --window 未指定でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders')
            ->assertExitCode(1);

        // Assert: notifications テーブルにレコードが作成されないこと
        $this->assertDatabaseCount('notifications', 0);
        Notification::assertNothingSent();
    }

    public function test_windowに不正値を指定してコマンドを実行すると失敗して通知が作られない(): void
    {
        // Arrange: 通知のフェイクを設定
        Notification::fake();

        // Act: 不正な --window を指定してコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'invalid'])
            ->assertExitCode(1);

        // Assert: notifications テーブルにレコードが作成されないこと
        $this->assertDatabaseCount('notifications', 0);
        Notification::assertNothingSent();
    }

    public function test_前日配信で翌日予約済み面談のコーチと受講者に通知と_d_b保存される(): void
    {
        // Arrange: 現在時刻を固定し、翌日（JST）の reserved 面談を作成
        $now = CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);

        [$student, $coach] = $this->createParties();
        $meeting = $this->createMeeting(
            student: $student,
            coach: $coach,
            scheduledAt: CarbonImmutable::parse('2027-01-03 14:00:00', 'Asia/Tokyo'),
            status: MeetingStatus::Reserved,
        );

        // Act: --window=eve でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutputToContain('Sent 2 meeting reminder notification(s) for window [eve].')
            ->assertExitCode(0);

        // Assert: 受講生・コーチ双方の notifications にメタ情報が保存されること
        $this->assertReminderStored($student, (int) $meeting->id, 'eve');
        $this->assertReminderStored($coach, (int) $meeting->id, 'eve');
    }

    public function test_前日配信で当日や翌々日やキャンセル・完了済みは送信されない(): void
    {
        // Arrange: 現在時刻を固定し、対象外条件の面談を複数作成
        $now = CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);
        Notification::fake();

        [$student, $coach] = $this->createParties();
        $this->createMeeting($student, $coach, CarbonImmutable::parse('2027-01-02 23:59:00', 'Asia/Tokyo'), MeetingStatus::Reserved);
        $this->createMeeting($student, $coach, CarbonImmutable::parse('2027-01-04 00:00:00', 'Asia/Tokyo'), MeetingStatus::Reserved);
        $this->createMeeting($student, $coach, CarbonImmutable::parse('2027-01-03 10:00:00', 'Asia/Tokyo'), MeetingStatus::Canceled);
        $this->createMeeting($student, $coach, CarbonImmutable::parse('2027-01-03 11:00:00', 'Asia/Tokyo'), MeetingStatus::Completed);

        // Act: --window=eve でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->assertExitCode(0);

        // Assert: 対象外のため通知が一切送信されないこと
        Notification::assertNothingSent();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_1時間前配信で55から65分後予約済み面談のコーチと受講者に通知と_d_b保存される(): void
    {
        // Arrange: 現在時刻を固定し、60分後の reserved 面談を作成
        $now = CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);

        [$student, $coach] = $this->createParties();
        $meeting = $this->createMeeting(
            student: $student,
            coach: $coach,
            scheduledAt: $now->addMinutes(60),
            status: MeetingStatus::Reserved,
        );

        // Act: --window=one_hour_before でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])
            ->expectsOutputToContain('Sent 2 meeting reminder notification(s) for window [one_hour_before].')
            ->assertExitCode(0);

        // Assert: 受講生・コーチ双方の notifications にメタ情報が保存されること
        $this->assertReminderStored($student, (int) $meeting->id, 'one_hour_before');
        $this->assertReminderStored($coach, (int) $meeting->id, 'one_hour_before');
    }

    public function test_1時間前配信で54分後や66分後や予約済み以外は送信されない(): void
    {
        // Arrange: 現在時刻を固定し、境界外・非 reserved の面談を作成
        $now = CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);
        Notification::fake();

        [$student, $coach] = $this->createParties();
        $this->createMeeting($student, $coach, $now->addMinutes(54), MeetingStatus::Reserved);
        $this->createMeeting($student, $coach, $now->addMinutes(66), MeetingStatus::Reserved);
        $this->createMeeting($student, $coach, $now->addMinutes(60), MeetingStatus::Canceled);
        $this->createMeeting($student, $coach, $now->addMinutes(60), MeetingStatus::Completed);

        // Act: --window=one_hour_before でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])
            ->assertExitCode(0);

        // Assert: 通知が送信されないこと
        Notification::assertNothingSent();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_同一配信区分を2回連続実行すると2回目は重複送信されない(): void
    {
        // Arrange: 翌日 reserved 面談を作成し、1回目の送信を完了させる
        $now = CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);

        [$student, $coach] = $this->createParties();
        $this->createMeeting(
            student: $student,
            coach: $coach,
            scheduledAt: CarbonImmutable::parse('2027-01-03 14:00:00', 'Asia/Tokyo'),
            status: MeetingStatus::Reserved,
        );

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);
        $firstCount = DB::table('notifications')->count();

        // Act: 同一ウィンドウで2回目を実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutputToContain('Sent 0 meeting reminder notification(s) for window [eve].')
            ->assertExitCode(0);

        // Assert: 新規レコードが増えていないこと
        $this->assertSame($firstCount, DB::table('notifications')->count());
    }

    public function test_前日配信済みの面談に1時間前配信を実行すると送信される(): void
    {
        // Arrange: 翌日面談に対して eve 送信済みの状態を作る
        $now = CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);

        [$student, $coach] = $this->createParties();
        $meeting = $this->createMeeting(
            student: $student,
            coach: $coach,
            scheduledAt: CarbonImmutable::parse('2027-01-03 10:00:00', 'Asia/Tokyo'),
            status: MeetingStatus::Reserved,
        );

        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])->assertExitCode(0);
        $beforeCount = DB::table('notifications')->count();

        // 同一面談を 1時間前ウィンドウ（09:00 に対して +60分の 10:00）へ移動する
        $meeting->update([
            'scheduled_at' => CarbonImmutable::parse('2027-01-02 10:00:00', 'Asia/Tokyo'),
        ]);

        // Act: one_hour_before を実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'one_hour_before'])
            ->expectsOutputToContain('Sent 2 meeting reminder notification(s) for window [one_hour_before].')
            ->assertExitCode(0);

        // Assert: eve とは別に one_hour_before が追加保存されること
        $this->assertSame($beforeCount + 2, DB::table('notifications')->count());
        $this->assertReminderStored($student, (int) $meeting->id, 'eve');
        $this->assertReminderStored($coach, (int) $meeting->id, 'eve');
        $this->assertReminderStored($student, (int) $meeting->id, 'one_hour_before');
        $this->assertReminderStored($coach, (int) $meeting->id, 'one_hour_before');
    }

    public function test_除外対象ユーザーがいると有効な側だけに通知が送信される(): void
    {
        // Arrange: 受講生は退会（SoftDelete）、コーチは有効な状態で面談を作成
        $now = CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Tokyo');
        CarbonImmutable::setTestNow($now);

        [$student, $coach] = $this->createParties();
        $student->delete();

        $meeting = $this->createMeeting(
            student: $student,
            coach: $coach,
            scheduledAt: CarbonImmutable::parse('2027-01-03 14:00:00', 'Asia/Tokyo'),
            status: MeetingStatus::Reserved,
        );

        // Act: --window=eve でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutputToContain('Sent 1 meeting reminder notification(s) for window [eve].')
            ->assertExitCode(0);

        // Assert: コーチのみに通知が保存されること
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $student->id]);
        $this->assertReminderStored($coach, (int) $meeting->id, 'eve');
    }

    public function test_対象0件でコマンドを実行すると正常終了して0件出力になる(): void
    {
        // Act: 面談データがない状態でコマンドを実行
        $this->artisan('notifications:send-meeting-reminders', ['--window' => 'eve'])
            ->expectsOutputToContain('Sent 0 meeting reminder notification(s) for window [eve].')
            ->assertExitCode(0);
    }

    public function test_スケジュール設定に前日配信の毎日09時日本時間が登録されている(): void
    {
        // Arrange: スケジュール一覧を取得
        $events = $this->findReminderEvents();

        // Act: --window=eve のイベントを検索
        $eveEvent = $events['eve'] ?? null;

        // Assert: 毎日 09:00 / Asia/Tokyo / withoutOverlapping(5) で登録されていること
        $this->assertInstanceOf(Event::class, $eveEvent);
        $this->assertSame('0 9 * * *', $eveEvent->expression);
        $this->assertSame('Asia/Tokyo', $eveEvent->timezone);
        $this->assertSame(5, $eveEvent->expiresAt);
    }

    public function test_スケジュール設定に1時間前配信の5分間隔日本時間が登録されている(): void
    {
        // Arrange: スケジュール一覧を取得
        $events = $this->findReminderEvents();

        // Act: --window=one_hour_before のイベントを検索
        $oneHourEvent = $events['one_hour_before'] ?? null;

        // Assert: */5 * * * * / Asia/Tokyo / withoutOverlapping(5) で登録されていること
        $this->assertInstanceOf(Event::class, $oneHourEvent);
        $this->assertSame('*/5 * * * *', $oneHourEvent->expression);
        $this->assertSame('Asia/Tokyo', $oneHourEvent->timezone);
        $this->assertSame(5, $oneHourEvent->expiresAt);
    }

    // テスト用の受講生・コーチを作成する
    private function createParties(): array
    {
        // プロジェクトの Enum / Factory に合わせて調整する
        $student = User::factory()->create();
        $coach = User::factory()->create();

        return [$student, $coach];
    }

    // テスト用の面談レコードを作成する
    private function createMeeting(
        User $student,
        User $coach,
        CarbonImmutable $scheduledAt,
        MeetingStatus $status,
    ): Meeting {
        // enrollments 側の必須カラムがある場合はここで合わせて生成する
        return Meeting::factory()->create([
            'student_id' => $student->id,
            'coach_id' => $coach->id,
            'scheduled_at' => $scheduledAt,
            'status' => $status,
        ]);
    }

    // notifications テーブルに指定ウィンドウの重複防止データが保存されているか検証する
    private function assertReminderStored(User $recipient, int $meetingId, string $window): void
    {
        $rows = DB::table('notifications')
            ->where('notifiable_type', $recipient->getMorphClass())
            ->where('notifiable_id', $recipient->getKey())
            ->get();

        $matched = $rows->contains(function (object $row) use ($meetingId, $window): bool {
            $data = json_decode((string) $row->data, true);

            return is_array($data)
                && ($data['notification_type'] ?? null) === 'meeting_reminder'
                && (int) ($data['meta']['meeting_id'] ?? $data['meeting_id'] ?? 0) === $meetingId
                && ($data['meta']['reminder_type'] ?? $data['reminder_type'] ?? null) === $window;
        });

        $this->assertTrue($matched, "notifications に meeting_id={$meetingId}, reminder_type={$window} が見つかりません。");
    }

    // Kernel に登録されたリマインダーコマンドのスケジュールを --window ごとに抽出する
    private function findReminderEvents(): array
    {
        // スケジュール定義を読み込んで対象コマンドを抽出する
        $schedule = app(Schedule::class);
        app(Kernel::class);

        $events = [];
        foreach ($schedule->events() as $event) {
            if (
                ! str_contains($event->command, SendMeetingRemindersCommand::class)
                && ! str_contains($event->command, 'notifications:send-meeting-reminders')
            ) {
                continue;
            }
            if (str_contains($event->command, MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE)) {
                $events[MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE] = $event;
            } elseif (str_contains($event->command, MeetingReminderNotification::WINDOW_EVE)) {
                $events[MeetingReminderNotification::WINDOW_EVE] = $event;
            }
        }

        return $events;
    }
}
