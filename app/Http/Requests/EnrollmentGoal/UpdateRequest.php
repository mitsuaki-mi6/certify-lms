<?php

declare(strict_types=1);

namespace App\Http\Requests\EnrollmentGoal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 個人学習目標の更新を検証する FormRequest。
 *
 * タイトルの必須・文字数制限および目標期日・詳細を検証する。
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
            'title' => ['required', 'string', 'max:100'],
            'target_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です',
            'title.max' => 'タイトルは100文字以内で入力してください',
            'target_date.date' => '有効な日付を入力してください',
            'description.max' => '詳細は1000文字以内で入力してください',
        ];
    }
}
