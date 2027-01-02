<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications\Mentoring;

use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

/**
 * 面談リマインダー通知クラス（MeetingReminderNotification）の単体テスト。
 * 送信チャネル、前日・1時間前メールの組み立て、URLボタン制御、通知データ内容を検証する。
 */
class MeetingReminderNotificationTest extends TestCase
{
    public function test_通知の送信手段_アプリ内通知とメールが返る(): void
    {
        // Arrange: 通知インスタンスを生成
        $notification = $this->makeNotification(
            window: MeetingReminderNotification::WINDOW_EVE,
            url: 'https://example.test/meet/room-1',
        );

        // Act: 送信チャネルを取得
        $channels = $notification->via(new \stdClass);

        // Assert: database と mail が返ること
        $this->assertSame(['database', 'mail'], $channels);
    }

    public function test_前日リマインドのメールに件名と面談情報と_ur_lボタンが含まれる(): void
    {
        // Arrange: 前日リマインド用の通知を生成
        $recipient = $this->makeUser(name: '山田 太郎');
        $meeting = $this->makeMeeting(
            id: 101,
            scheduledAt: '2027-01-03 10:00:00',
            durationMinutes: 60,
            topic: '学習計画の相談',
            certificationName: '基本情報技術者',
            meetingUrlSnapshot: 'https://example.test/meet/snapshot-101',
        );
        $notification = new MeetingReminderNotification(
            meeting: $meeting,
            recipient: $recipient,
            window: MeetingReminderNotification::WINDOW_EVE,
            title: '【Certify LMS】前日リマインド：明日の面談について',
            message: '明日の面談リマインドです。',
            url: 'https://example.test/meet/override-101',
        );

        // Act: メールメッセージを組み立て
        $mail = $notification->toMail($recipient);

        // Assert: 件名・宛名・本文・アクションボタンが含まれること
        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('【Certify LMS】前日リマインド：明日の面談について', $mail->subject);
        $this->assertSame('山田 太郎様', $mail->greeting);
        $this->assertContains('明日の面談リマインドです。', $mail->introLines);
        $this->assertContains('【面談日時】 2027年01月03日(日) 10:00～11:00', $mail->introLines);
        $this->assertContains('【資格】 基本情報技術者', $mail->introLines);
        $this->assertContains('【相談内容】 学習計画の相談', $mail->introLines);
        $this->assertSame('面談URLを開く', $mail->actionText);
        $this->assertSame('https://example.test/meet/override-101', $mail->actionUrl);
        $this->assertSame('運営事務局', $mail->salutation);
    }

    public function test_1時間前リマインドのメールに件名と面談情報と_ur_lボタンが含まれる(): void
    {
        // Arrange: 1時間前リマインド用の通知を生成（$url 未指定時はスナップショットを利用）
        $recipient = $this->makeUser(name: '佐藤 花子');
        $meeting = $this->makeMeeting(
            id: 202,
            scheduledAt: '2027-01-02 18:00:00',
            durationMinutes: 30,
            topic: '模擬試験の振り返り',
            certificationName: '応用情報技術者',
            meetingUrlSnapshot: 'https://example.test/meet/snapshot-202',
        );
        $notification = new MeetingReminderNotification(
            meeting: $meeting,
            recipient: $recipient,
            window: MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE,
            title: '【Certify LMS】1時間前リマインド まもなく面談が始まります',
            message: '本日の面談の直前リマインドです。',
        );

        // Act: メールメッセージを組み立て
        $mail = $notification->toMail($recipient);

        // Assert: 件名・宛名・本文・スナップショット由来のボタンが含まれること
        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('【Certify LMS】1時間前リマインド まもなく面談が始まります', $mail->subject);
        $this->assertSame('佐藤 花子様', $mail->greeting);
        $this->assertContains('本日の面談の直前リマインドです。', $mail->introLines);
        $this->assertContains('【面談日時】 2027年01月02日(土) 18:00～18:30', $mail->introLines);
        $this->assertContains('【資格】 応用情報技術者', $mail->introLines);
        $this->assertContains('【相談内容】 模擬試験の振り返り', $mail->introLines);
        $this->assertSame('面談URLを開く', $mail->actionText);
        $this->assertSame('https://example.test/meet/snapshot-202', $mail->actionUrl);
        $this->assertSame('運営事務局', $mail->salutation);
    }

    public function test_面談_ur_lがnullかつスナップショットも空だと_ur_lボタンが付与されない(): void
    {
        // Arrange: URL・スナップショットともに空の面談で通知を生成
        $notification = $this->makeNotification(
            window: MeetingReminderNotification::WINDOW_EVE,
            url: null,
            meetingUrlSnapshot: null,
        );

        // Act: メールメッセージを組み立て
        $mail = $notification->toMail($this->makeUser());

        // Assert: アクションボタンが付与されないこと
        $this->assertNull($mail->actionUrl);
        $this->assertNull($mail->actionText);
    }

    public function test_通知データに種別と面談_i_dとリマインダー種別が含まれる(): void
    {
        // Arrange: 重複防止判定に使う識別子を含む通知を生成
        $meeting = $this->makeMeeting(
            id: 303,
            scheduledAt: '2027-01-03 14:00:00',
            durationMinutes: 60,
            topic: '進捗確認',
            certificationName: '基本情報技術者',
            meetingUrlSnapshot: null,
        );
        $recipient = $this->makeUser(name: '鈴木 一郎');
        $notification = new MeetingReminderNotification(
            meeting: $meeting,
            recipient: $recipient,
            window: MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE,
            title: '【Certify LMS】1時間前リマインド まもなく面談が始まります',
            message: '本日の面談の直前リマインドです。',
            url: null,
        );

        // Act: DB保存用の配列データを取得
        $payload = $notification->toArray($recipient);

        // Assert: notification_type / meeting_id / reminder_type が含まれること
        $this->assertSame('meeting_reminder', $payload['notification_type'] ?? null);
        $this->assertSame(303, $payload['meta']['meeting_id'] ?? $payload['meeting_id'] ?? null);
        $this->assertSame(
            MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE,
            $payload['meta']['reminder_type'] ?? $payload['reminder_type'] ?? null,
        );
    }

    // テスト用User を生成する
    private function makeUser(string $name = 'テストユーザー'): User
    {
        $user = new User;
        $user->name = $name;

        return $user;
    }

    // 資格・受講登録リレーションを紐づけたテスト用の Meeting を生成する
    private function makeMeeting(
        int $id,
        string $scheduledAt,
        int $durationMinutes,
        string $topic,
        string $certificationName,
        ?string $meetingUrlSnapshot,
    ): Meeting {
        // 資格名を持つ Certification モデルを生成する
        $certification = new Certification;
        $certification->name = $certificationName;

        // Enrollment に資格リレーションをメモリ上で紐づける
        $enrollment = new Enrollment;
        $enrollment->setRelation('certification', $certification);

        // 面談日時・所要時間・相談内容・URLスナップショットを設定する
        $meeting = new Meeting;
        $meeting->id = $id;
        $meeting->scheduled_at = CarbonImmutable::parse($scheduledAt, 'Asia/Tokyo');
        $meeting->duration_minutes = $durationMinutes;
        $meeting->topic = $topic;
        $meeting->meeting_url_snapshot = $meetingUrlSnapshot;
        // 受講登録リレーションをメモリ上で紐づける
        $meeting->setRelation('enrollment', $enrollment);

        return $meeting;
    }

    // テスト用の MeetingReminderNotificationを生成
    private function makeNotification(
        string $window,
        ?string $url,
        ?string $meetingUrlSnapshot = 'https://example.test/meet/default',
    ): MeetingReminderNotification {
        // 宛先ユーザーと面談モデルを組み立てる
        $recipient = $this->makeUser();
        $meeting = $this->makeMeeting(
            id: 1,
            scheduledAt: '2027-01-03 10:00:00',
            durationMinutes: 60,
            topic: '相談内容',
            certificationName: '資格名',
            meetingUrlSnapshot: $meetingUrlSnapshot,
        );

        // 検証対象の Notification を返却する
        return new MeetingReminderNotification(
            meeting: $meeting,
            recipient: $recipient,
            window: $window,
            title: 'テストタイトル',
            message: 'テストメッセージ',
            url: $url,
        );
    }
}
