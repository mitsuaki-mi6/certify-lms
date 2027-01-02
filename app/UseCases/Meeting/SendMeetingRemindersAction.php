<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use App\Services\NotificationEligibilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 面談リマインダー通知（前日・1時間前）を抽出し、対象当事者へ同期送信する Action。
 *
 * `meetings` テーブルから指定ウィンドウの予約済み面談を `chunk(100)` で取得し、
 * `NotificationEligibilityService` による受信者判定と `notifications` テーブルの JSON 重複検査を
 * 行ったうえで `MeetingReminderNotification` を送信する。
 */
final class SendMeetingRemindersAction
{
    private const CHUNK_SIZE = 100;

    private const TIMEZONE = 'Asia/Tokyo';

    private const NOTIFICATION_TYPE = 'meeting_reminder';

    public function __construct(
        private readonly NotificationEligibilityService $eligibilityService,
    ) {}

    /**
     * 指定ウィンドウ（eve / one_hour_before）のリマインダーを送信し、送信件数を返す。
     */
    public function __invoke(string $window, ?CarbonImmutable $now = null): int
    {
        $referenceNow = ($now ?? CarbonImmutable::now(self::TIMEZONE))->timezone(self::TIMEZONE);
        [$startAt, $endAt] = $this->resolveWindowRange($window, $referenceNow);

        $sentCount = 0;

        // 予約済みかつ対象ウィンドウ内の面談を 100 件ずつ処理する
        Meeting::query()
            ->with(['student', 'coach', 'enrollment.certification'])
            ->where('status', MeetingStatus::Reserved)
            ->whereBetween('scheduled_at', [$startAt, $endAt])
            ->orderBy('id')
            ->chunk(self::CHUNK_SIZE, function (Collection $meetings) use ($window, &$sentCount): void {
                foreach ($meetings as $meeting) {
                    $sentCount += $this->dispatchForMeeting($meeting, $window);
                }
            });

        return $sentCount;
    }

    /**
     * 1 件の面談について、対象当事者（受講生・コーチ）へ重複なく送信する。
     *
     * 片方が除外対象でも、もう片方が有効であれば有効な側には配信する。
     */
    private function dispatchForMeeting(Meeting $meeting, string $window): int
    {
        $recipients = array_values(array_filter([
            $meeting->student,
            $meeting->coach,
        ], static fn (mixed $user): bool => $user instanceof User));

        if ($recipients === []) {
            return 0;
        }

        // 受講生・コーチの配信可否は共通サービスに委譲する
        $eligibleRecipients = $this->eligibilityService->filterEligible($recipients);

        $sent = 0;

        foreach ($eligibleRecipients as $recipient) {
            // 同一ユーザー・同一面談・同一リマインダー種別の通知が既にあればスキップする
            if ($this->alreadyDispatched($recipient, (int) $meeting->id, $window)) {
                continue;
            }

            [$title, $message] = $this->buildNotificationCopy($meeting, $window);

            $recipient->notify(new MeetingReminderNotification(
                meeting: $meeting,
                recipient: $recipient,
                window: $window,
                title: $title,
                message: $message,
                url: $meeting->meeting_url_snapshot,
            ));

            $sent++;
        }

        return $sent;
    }

    /**
     * `notifications` テーブルの JSON データから重複配信済みかを判定する。
     */
    private function alreadyDispatched(User $recipient, int $meetingId, string $window): bool
    {
        return DB::table('notifications')
            ->where('notifiable_type', $recipient->getMorphClass())
            ->where('notifiable_id', $recipient->getKey())
            ->where('data->notification_type', self::NOTIFICATION_TYPE)
            ->where('data->meeting_id', $meetingId)
            ->where('data->reminder_type', $window)
            ->exists();
    }

    /**
     * ウィンドウ（eve / one_hour_before）に応じた抽出期間 [開始, 終了] を返す。
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveWindowRange(string $window, CarbonImmutable $now): array
    {
        return match ($window) {
            MeetingReminderNotification::WINDOW_EVE => [
                $now->addDay()->startOfDay(),
                $now->addDay()->endOfDay(),
            ],
            MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE => [
                $now->addMinutes(55),
                $now->addMinutes(65),
            ],
            default => throw new \InvalidArgumentException("Unsupported reminder window: {$window}"),
        };
    }

    /**
     * アプリ内通知一覧用のタイトル・短い本文をメール例に合わせて組み立てる。
     *
     * @return array{0: string, 1: string}
     */
    private function buildNotificationCopy(Meeting $meeting, string $window): array
    {
        $certificationName = (string) ($meeting->enrollment?->certification?->name ?? '面談');
        $scheduledLabel = $meeting->scheduled_at !== null
            ? CarbonImmutable::parse($meeting->scheduled_at)->timezone(self::TIMEZONE)->format('Y/m/d H:i')
            : '';

        if ($window === MeetingReminderNotification::WINDOW_EVE) {
            return [
                '【Certify LMS】前日リマインド：明日の面談について',
                "明日の面談リマインドです。（{$certificationName} / {$scheduledLabel}）",
            ];
        }

        return [
            '【Certify LMS】1時間前リマインド まもなく面談が始まります',
            "本日の面談の直前リマインドです。（{$certificationName} / {$scheduledLabel}）",
        ];
    }
}
