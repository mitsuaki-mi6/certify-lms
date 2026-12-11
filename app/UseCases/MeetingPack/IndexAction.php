<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * 管理者向けの面談パック一覧の表示・検索・絞り込み用データを準備する Action。
 *
 * キーワード（SKU名）およびステータスで絞り込みを行い、ページネーションで取得する。
 *
 * @param  array{
 *     keyword?: string|null,
 *     status?: string|null,
 * }  $filters
 *
 * @return array{
 *     plans: LengthAwarePaginator<int, MeetingPack>,
 *     keyword: string,
 *     status: string,
 * }
 */
final class IndexAction
{
    // 1ページあたりの表示件数
    private const PER_PAGE = 20;

    /**
     * @param  array{
     *     keyword?: string|null,
     *     status?: string|null,
     * }  $filters
     *
     * @return array<string, mixed>
     */
    public function __invoke(array $filters = []): array
    {
        // 空文字へ正規化
        $keyword = isset($filters['keyword']) ? (string) $filters['keyword'] : '';
        $status = isset($filters['status']) ? (string) $filters['status'] : '';

        // 一覧表示で参照する作成者・更新者リレーションを事前読み込み
        $query = MeetingPack::query()
            ->with(['createdBy', 'updatedBy']);

        // SKU名による部分一致検索
        if ($keyword !== '') {
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('name', 'like', "%{$keyword}%");
            });
        }

        // 定義済みのステータス値のみ絞り込み
        if (
            $status !== '' && in_array($status, [
                MeetingPackStatus::Draft->value,
                MeetingPackStatus::Published->value,
                MeetingPackStatus::Archived->value,
            ], true)
        ) {
            $query->where('status', $status);
        }

        // モデルの並び順スコープ（sort_order 昇順・作成日時降順）を適用し、検索条件を保持したままページネーションする
        $plans = $query
            ->ordered()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'plans' => $plans,
            'keyword' => $keyword,
            'status' => $status,
        ];
    }
}
