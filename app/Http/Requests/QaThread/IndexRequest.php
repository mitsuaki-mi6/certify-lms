<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 質問掲示板一覧の検索・絞り込みクエリパラメータを検証する FormRequest。
 *
 * 検索キーワード・資格ID・解決状態・ページ番号のクエリパラメータを検証する。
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
        return [
            'keyword' => ['nullable', 'string', 'max:100'],
            'certification_id' => ['nullable', 'ulid'],
            'status' => ['nullable', 'string', 'in:unresolved,resolved'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'keyword.max' => 'キーワードは100文字以内で入力してください',
            'certification_id.ulid' => '公開中の資格を選んでください',
            'status.in' => '正しいステータスを選択してください',
            'page.integer' => 'ページ番号は整数で入力してください',
            'page.min' => 'ページ番号は1以上で入力してください',
        ];
    }
}
