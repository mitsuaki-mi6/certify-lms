<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * 面談リマインダー通知（前日・1時間前）をアプリ内通知およびメールで送信する Notification。
 *
 * `BasePortalNotification` を継承し、重複防止用の `meeting_id` / `reminder_type` を
 * `meta` に含めて `notifications` テーブルの `data` へ保存する。
 */
class MeetingReminderNotification extends BasePortalNotification
{
    public const WINDOW_EVE = 'eve';

    public const WINDOW_ONE_HOUR_BEFORE = 'one_hour_before';

    public function __construct(
        private readonly Meeting $meeting,
        private readonly User $recipient,
        private readonly string $window,
        string $title,
        string $message,
        ?string $url = null,
        ?string $bodyPreview = null,
        ?string $body = null,
    ) {
        // 重複防止（notifications テーブルの JSON 照合）で参照する識別子を meta に格納する
        parent::__construct(
            title: $title,
            message: $message,
            url: $url,
            bodyPreview: $bodyPreview,
            body: $body,
            meta: [
                'meeting_id' => $this->meeting->id,
                'reminder_type' => $this->window,
            ],
        );
    }

    /**
     * 通知種別（data.notification_type）を返す。
     */
    protected function notificationType(): string
    {
        return 'meeting_reminder';
    }

    /**
     * 配信タイミング（前日 / 1時間前）に応じた件名・本文・面談URLボタンを組み立てる。
     */
    public function toMail(object $notifiable): MailMessage
    {
        $isEve = $this->window === self::WINDOW_EVE;

        // 配信タイミングごとの件名とリード文を決定する
        $subject = $isEve
            ? '【Certify LMS】前日リマインド：明日の面談について'
            : '【Certify LMS】1時間前リマインド まもなく面談が始まります';

        $lead = $isEve
            ? '明日の面談リマインドです。'
            : '本日の面談の直前リマインドです。';

        $recipientName = (string) ($this->recipient->name ?? '');
        $certificationName = (string) ($this->meeting->enrollment?->certification?->name ?? '');
        $topic = (string) ($this->meeting->topic ?? '');
        $meetingUrl = $this->url ?? (string) ($this->meeting->meeting_url_snapshot ?? '');

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting($recipientName.'様')
            ->line($lead)
            ->line('【面談日時】 '.$this->formatScheduledAt())
            ->line('【資格】 '.$certificationName)
            ->line('【相談内容】 '.$topic);

        // 面談URLがある場合のみアクションボタンを付与する
        if ($meetingUrl !== '') {
            $mail->action('面談URLを開く', $meetingUrl);
        }

        return $mail->salutation('運営事務局');
    }

    /**
     * 面談開始日時を JST の表示用文字列（終了時刻があれば範囲表示）へ整形する。
     */
    private function formatScheduledAt(): string
    {
        if ($this->meeting->scheduled_at === null) {
            return '';
        }

        $start = CarbonImmutable::parse($this->meeting->scheduled_at)->timezone('Asia/Tokyo');
        $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
        $weekday = $weekdays[$start->dayOfWeek] ?? '';

        $durationMinutes = (int) ($this->meeting->duration_minutes ?? 0);
        if ($durationMinutes > 0) {
            $end = $start->addMinutes($durationMinutes);

            return sprintf(
                '%s(%s) %s～%s',
                $start->format('Y年m月d日'),
                $weekday,
                $start->format('H:i'),
                $end->format('H:i'),
            );
        }

        return sprintf(
            '%s(%s) %s',
            $start->format('Y年m月d日'),
            $weekday,
            $start->format('H:i'),
        );
    }
}
