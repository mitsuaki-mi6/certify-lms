<?php

declare(strict_types=1);

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 通知一覧のクエリパラメータを検証する FormRequest。
 *
 * タブ指定（all / unread、範囲外は既定値にフォールバック）およびページ番号を検証する。
 */
class IndexRequest extends FormRequest
{
    // 認可はルート/Policy側で制御するため常に許可
    public function authorize(): bool
    {
        return true;
    }

    // tab に all / unread 以外が渡された場合、エラーにせず既定値（all）へフォールバックする
    protected function prepareForValidation(): void
    {
        if (! $this->has('tab')) {
            return;
        }

        $tab = $this->input('tab');

        if (! is_string($tab) || ! in_array($tab, ['all', 'unread'], true)) {
            $this->merge(['tab' => 'all']);
        }
    }

    // クエリパラメータ（tab / page）のバリデーションルールを定義する
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', 'in:all,unread'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    // バリデーションエラー時のメッセージ（句点なし・tab はフォールバックのため対象外）を定義する
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'page.integer' => 'ページ番号は整数で入力してください',
            'page.min' => 'ページ番号は1以上で入力してください',
        ];
    }
}
