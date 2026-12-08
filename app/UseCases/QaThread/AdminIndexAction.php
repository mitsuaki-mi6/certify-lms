<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaThread;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * 管理者用の質問掲示板一覧 (/admin/qa-board) の表示・検索・絞り込み用データを準備する Action。
 *
 * 公開停止中の資格を含む全資格のスレッドを対象に、新着順（20件/ページ）で取得する。
 *
 * @param  array{
 *     keyword?: string|null,
 *     certification_id?: string|null,
 *     status?: string|null,
 * }  $filters
 *
 * @return array{
 *     threads: LengthAwarePaginator<int, QaThread>,
 *     certifications: Collection<int, Certification>,
 * }
 */
final class AdminIndexAction
{
    private const PER_PAGE = 20;

    /**
     * @param  array{
     *     keyword?: string|null,
     *     certification_id?: string|null,
     *     status?: string|null,
     * }  $filters
     *
     * @return array<string, mixed>
     */
    public function __invoke(array $filters = []): array
    {
        // 投稿者・資格・回答件数をまとめて取得するベースクエリ（公開停止中の資格も含めて全件対象）
        $query = QaThread::query()
            ->with(['user', 'certification'])
            ->withCount('replies');

        // 資格IDでの絞り込み
        if (! empty($filters['certification_id'])) {
            $query->where('certification_id', $filters['certification_id']);
        }

        // 解決ステータスでの絞り込み
        if (! empty($filters['status']) && in_array($filters['status'], [
            QaThreadStatus::Unresolved->value,
            QaThreadStatus::Resolved->value,
        ], true)) {
            $query->where('status', $filters['status']);
        }

        // キーワード検索（タイトル＋質問本文＋回答本文の部分一致）
        if (! empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('title', 'like', "%{$keyword}%")
                    ->orWhere('body', 'like', "%{$keyword}%")
                    ->orWhereHas('replies', function (Builder $replyQuery) use ($keyword): void {
                        $replyQuery->where('body', 'like', "%{$keyword}%");
                    });
            });
        }

        // 新着順で20件ページネーションし、検索・絞り込み条件をクエリ文字列で維持する
        $threads = $query
            ->latest('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // 絞り込みUI用の資格一覧（公開停止中を含む全資格）を取得する
        $certifications = Certification::query()
            ->orderBy('id')
            ->get();

        return [
            'threads' => $threads,
            'certifications' => $certifications,
        ];
    }
}
