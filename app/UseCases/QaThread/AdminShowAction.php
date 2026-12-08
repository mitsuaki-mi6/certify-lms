<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 管理者用の質問掲示板詳細 (/admin/qa-board/{thread}) の表示用データを準備する Action。
 *
 * 質問スレッドの投稿者・資格情報（公開停止中含む）と、紐づく回答一覧（回答者の投稿者情報付き）を取得する。
 *
 * @return array{
 *     thread: QaThread,
 * }
 */
final class AdminShowAction
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(QaThread $thread): array
    {
        // スレッドの投稿者・資格と、回答一覧（古い順＋回答者情報）をまとめて読み込む
        $thread->load([
            'user',
            'certification',
            'replies' => function ($query): void {
                $query->with('user')->oldest('created_at');
            },
        ]);

        return [
            'thread' => $thread,
        ];
    }
}
