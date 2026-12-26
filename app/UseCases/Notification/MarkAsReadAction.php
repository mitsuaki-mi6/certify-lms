<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知の個別既読化と遷移先URLの決定を行う Action。
 *
 * 未読通知のみ既読日時を記録し、関連業務画面の URL（未設定時は通知詳細ルート）を返す。
 *
 * @return array{
 *     redirectUrl: string,
 * }
 */
final class MarkAsReadAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(DatabaseNotification $notification): array
    {
        // 既に既読の場合は上書きせず、未読のみ既読日時を記録する
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        // 遷移先業務画面 URL が設定されていれば優先し、なければ通知詳細画面へ誘導する
        $data = is_array($notification->data) ? $notification->data : [];
        $url = $data['url'] ?? null;

        $redirectUrl = is_string($url) && $url !== '' && $this->isSafeRedirectUrl($url)
            ? $url
            : route('notifications.show', $notification);

        return [
            'redirectUrl' => $redirectUrl,
        ];
    }

    // アプリ内相対パスまたは同一ホストの URL のみ遷移先として許可する
    private function isSafeRedirectUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($appHost) && $appHost !== '' && hash_equals($appHost, $parts['host']);
    }
}
