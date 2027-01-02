<?php

declare(strict_types=1);

namespace App\Console\Commands\Mentoring;

use App\Notifications\MeetingReminderNotification;
use App\UseCases\Meeting\SendMeetingRemindersAction;
use Illuminate\Console\Command;

/**
 * 面談リマインダー通知（前日・1時間前）を送信する Artisan コマンド。
 */
final class SendMeetingRemindersCommand extends Command
{
    protected $signature = 'notifications:send-meeting-reminders
        {--window= : 配信タイミング（eve または one_hour_before）}';

    protected $description = '予約済み面談の前日・1時間前リマインダー通知を送信する。';

    private const ALLOWED_WINDOWS = [
        MeetingReminderNotification::WINDOW_EVE,
        MeetingReminderNotification::WINDOW_ONE_HOUR_BEFORE,
    ];

    public function handle(SendMeetingRemindersAction $action): int
    {
        // --window オプションの前後空白を除去して文字列として取得する
        $windowOption = $this->option('window');
        $window = is_string($windowOption) ? trim($windowOption) : '';

        // 未指定または想定外の値ならエラーを出して終了コード 1 で返す
        if (! in_array($window, self::ALLOWED_WINDOWS, true)) {
            $this->error('Invalid --window option. Allowed values: eve, one_hour_before.');

            return self::FAILURE;
        }

        // Action を実行してリマインダー通知を送信する
        $sentCount = $action($window);

        // 送信件数を標準出力に表示する
        $this->info("Sent {$sentCount} meeting reminder notification(s) for window [{$window}].");

        return self::SUCCESS;
    }
}
