<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EnrollmentGoalFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受講登録ごとの個人学習目標を表す Model。
 *
 * 受講生本人が受講登録(Enrollment)単位で目標を管理し、達成状態は achieved_at の有無で扱う
 * (未達成: null / 達成済: 達成日時)。親の Enrollment が物理削除された場合は DB の CASCADE で連動削除される。
 *
 * 関連: Enrollment(受講登録)
 * scope: orderedForDisplay()(未達成優先 → 期日昇順/NULL後ろ → 作成日時降順)
 */
class EnrollmentGoal extends Model
{
    /** @use HasFactory<EnrollmentGoalFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'enrollment_id',
        'title',
        'description',
        'target_date',
        'achieved_at',
    ];

    protected $casts = [
        'target_date' => 'date',
        'achieved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope('ordered_for_display', function (Builder $query): void {
            $query
                ->orderByRaw('achieved_at IS NOT NULL')
                ->orderByRaw('target_date IS NULL')
                ->orderBy('target_date')
                ->orderByDesc('created_at');
        });
    }

    /**
     * 達成状態が分かりやすい表示順で並べる scope。
     *
     * - 未達成(achieved_at IS NULL)を優先し、達成済は末尾
     * - 目標期日が近い順(NULL は後ろ)
     * - 作成日時の新しい順
     */
    public function scopeOrderedForDisplay(Builder $query): Builder
    {
        return $query
            ->orderByRaw('achieved_at IS NOT NULL')
            ->orderByRaw('target_date IS NULL')
            ->orderBy('target_date')
            ->orderByDesc('created_at');
    }
}
