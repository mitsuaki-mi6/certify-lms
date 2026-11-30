<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 質問掲示板一覧の検索・絞り込みクエリパラメータを検証する FormRequest。
 *
 * 検索キーワード・資格ID・解決状態のクエリパラメータを検証する。
 * 存在しない・公開停止中の資格IDや不正なステータス値を弾く。
 */
class IndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $certificationExistsRule = Rule::exists('certifications', 'id');

        // 管理者以外は公開済資格のみ対象とする
        if ($this->user()?->role !== UserRole::Admin) {
            $certificationExistsRule = $certificationExistsRule->where('is_published', true);
        }

        return [
            'keyword' => ['nullable', 'string', 'max:100'],
            'certification_id' => ['nullable', 'string', $certificationExistsRule],
            'status' => ['nullable', 'string', 'in:unresolved,resolved'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'keyword.max' => 'キーワードは100文字以内で入力してください',
            'certification_id.exists' => '公開中の資格を選択してください',
            'status.in' => '正しいステータスを選択してください',
        ];
    }
}
