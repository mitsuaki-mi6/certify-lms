<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 質問スレッド新規投稿を検証する FormRequest。
 *
 * 資格・タイトル・本文の必須および文字数制限を検証する。
 */
class StoreRequest extends FormRequest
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
            'certification_id' => ['required', 'ulid', Rule::exists('certifications', 'id')->where('status', 'published')],
            'title' => ['required', 'string', 'max:200', 'not_regex:/\A[\s\p{Z}]*\z/u'],
            'body' => ['required', 'string', 'max:5000', 'not_regex:/\A[\s\p{Z}]*\z/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'certification_id.required' => '資格は必須です',
            'certification_id.ulid' => '公開中の資格を選んでください',
            'certification_id.exists' => '公開中の資格を選んでください',
            'title.required' => 'タイトルは必須です',
            'title.max' => 'タイトルは200文字以内で入力してください',
            'title.not_regex' => 'タイトルを入力してください',
            'body.required' => '質問は必須です',
            'body.max' => '質問は5000文字以内で入力してください',
            'body.not_regex' => '質問を入力してください',
        ];
    }
}
