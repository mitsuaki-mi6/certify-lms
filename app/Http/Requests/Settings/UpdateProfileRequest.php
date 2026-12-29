<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * プロフィール情報の更新を検証する FormRequest。
 *
 * 氏名・自己紹介・面談URL（コーチ向け）の入力値を検証する。
 */
class UpdateProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:50', 'not_regex:/\A[\s\p{Z}]*\z/u'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'meeting_url' => ['nullable', 'url', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '氏名は必須です',
            'name.max' => '氏名は50文字以内で入力してください',
            'name.not_regex' => '氏名を入力してください',
            'bio.max' => '自己紹介は1000文字以内で入力してください',
            'meeting_url.url' => '固定面談 URL は有効な URL 形式で入力してください',
            'meeting_url.max' => '固定面談 URL は500文字以内で入力してください',
        ];
    }
}
