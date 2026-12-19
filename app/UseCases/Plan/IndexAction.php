<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Enums\UserStatus;
use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * 管理者向けのプラン一覧の表示・検索・絞り込み用データを準備する Action。
 *
 * キーワード（プラン名）およびステータスで絞り込みを行い、ページネーションで取得する。
 *
 * @param  array{
 *     keyword?: string|null,
 *     status?: string|null,
 * }  $filters
 *
 * @return array{
 *     plans: LengthAwarePaginator<int, Plan>,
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

        // 一覧表示で参照する受講者数（退会済みユーザーを除外した対象プラン紐づきユーザー数）や関連情報を取得
        $query = Plan::query()
            ->with(['createdBy', 'updatedBy'])
            ->withCount([
                'users' => static function ($q): void {
                    $q->where('status', '!=', UserStatus::Withdrawn->value);
                },
            ]);

        // プラン名による部分一致検索
        if ($keyword !== '') {
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('name', 'like', "%{$keyword}%");
            });
        }

        // 定義済みのステータス値のみ絞り込み
        if (
            $status !== '' && in_array($status, [
                PlanStatus::Draft->value,
                PlanStatus::Published->value,
                PlanStatus::Archived->value,
            ], true)
        ) {
            $query->where('status', $status);
        }

        // 「公開中 → 下書き → アーカイブ」優先 + 並び順 昇順 + 作成日時 降順で並び替え、検索条件を保持したままページネーションする
        $plans = $query
            ->orderByRaw(
                'CASE status WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 ELSE 4 END',
                [
                    PlanStatus::Published->value,
                    PlanStatus::Draft->value,
                    PlanStatus::Archived->value,
                ]
            )
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'plans' => $plans,
            'keyword' => $keyword,
            'status' => $status,
        ];
    }
}
