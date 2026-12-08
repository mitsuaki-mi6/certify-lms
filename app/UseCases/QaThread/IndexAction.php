<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * 質問掲示板一覧 (PG01) の表示・検索・絞り込み用データを準備する Action。
 *
 * 受講生は公開済資格のスレッド、コーチは担当資格のスレッドのみを新着順（20件/ページ）で取得する。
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
final class IndexAction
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
    public function __invoke(User $user, array $filters = []): array
    {
        // 投稿者・資格・回答件数をまとめて取得するベースクエリを組み立てる
        $query = QaThread::query()
            ->with(['user', 'certification'])
            ->withCount('replies');

        // 閲覧対象資格の制御（コーチは公開済かつ担当資格、受講生は公開済資格のみ）
        if ($user->role === UserRole::Coach) {
            $certificationIds = $user->coachingCertificationIds();
            $query->whereHas('certification', function (Builder $q) use ($certificationIds): void {
                $q->published()
                    ->whereIn('id', $certificationIds);
            });
        } else {
            $query->whereHas('certification', function (Builder $q): void {
                $q->published();
            });
        }

        // 資格IDでの絞り込み
        if (! empty($filters['certification_id'])) {
            $query->where('certification_id', $filters['certification_id']);
        }

        // 解決ステータスでの絞り込み
        if (
            ! empty($filters['status']) && in_array($filters['status'], [
                QaThreadStatus::Unresolved->value,
                QaThreadStatus::Resolved->value,
            ], true)
        ) {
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

        // 絞り込みUI用の資格一覧を取得する（コーチは公開済かつ担当資格のみ）
        $certifications = $user->role === UserRole::Coach
            ? Certification::query()
                ->published()
                ->whereIn('id', $user->coachingCertificationIds())
                ->orderBy('id')
                ->get()
            : Certification::query()
                ->published()
                ->orderBy('id')
                ->get();

        return [
            'threads' => $threads,
            'certifications' => $certifications,
        ];
    }
}
