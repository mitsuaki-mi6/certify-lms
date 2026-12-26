<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ポータル通知（DB 保存・メール送信）の共通クラス。
 *
 * 各イベント用通知クラスはこのクラスを継承し、
 * notificationType() で通知種別（chat_message_received など）を返す。
 */
abstract class BasePortalNotification extends Notification
{
    use Queueable;

    /**
     * @param string $title 通知タイトル
     * @param string $message 通知の短い本文（一覧表示用）
     * @param string|null $url 遷移先 URL
     * @param string|null $bodyPreview 本文プレビュー（一覧表示用）
     * @param string|null $body 本文全文（詳細表示用）
     * @param array<string, mixed> $meta イベント固有の追加データ
     */
    public function __construct(
        protected readonly string $title,
        protected readonly string $message,
        protected readonly ?string $url = null,
        protected readonly ?string $bodyPreview = null,
        protected readonly ?string $body = null,
        protected readonly array $meta = [],
    ) {}

    /**
     * 通知種別（data.notification_type）を返す。
     */
    abstract protected function notificationType(): string;

    /**
     * 配信チャネルを返す。
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * メール通知の内容を組み立てる。
     */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Certify LMS '.$this->title)
            ->greeting('Certify LMS をご利用の皆様へ')
            ->line($this->message);

        if ($this->bodyPreview !== null && $this->bodyPreview !== '') {
            $mail->line($this->bodyPreview);
        }

        if ($this->url !== null && $this->url !== '') {
            $mail->action('内容を確認する', $this->url);
        }

        return $mail->salutation('Certify LMS 運営チーム');
    }

    /**
     * notifications テーブルの data カラムに保存する配列を返す。
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return array_merge($this->meta, [
            'notification_type' => $this->notificationType(),
            'title' => $this->title,
            'message' => $this->message,
            'body_preview' => $this->bodyPreview,
            'body' => $this->body,
            'url' => $this->url,
        ]);
    }
}
