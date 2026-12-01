<?php

declare(strict_types=1);

namespace App\Http\Requests\QaReply;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 質問スレッドの回答更新を検証する FormRequest。
 *
 * 回答本文の必須および文字数制限を検証する。
 */
class UpdateRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:5000', 'not_regex:/\A[\s\p{Z}]*\z/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => '回答は必須です',
            'body.max' => '回答は5000文字以内で入力してください',
            'body.not_regex' => '回答を入力してください',
        ];
    }
}
