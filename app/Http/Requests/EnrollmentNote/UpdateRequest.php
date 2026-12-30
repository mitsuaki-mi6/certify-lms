<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentNote;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 受講生メモの更新を検証する FormRequest。
 *
 * メモ本文の必須・文字数制限（2000文字）・空白のみ不可を検証する。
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
            'body' => ['required', 'string', 'max:2000', 'not_regex:/\A[\s\p{Z}]*\z/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'メモ本文は必須です',
            'body.max' => 'メモ本文は2000文字以内で入力してください',
            'body.not_regex' => 'メモ本文を入力してください',
        ];
    }
}
