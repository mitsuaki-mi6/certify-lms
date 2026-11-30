<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Enums\UserRole;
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
        $certificationExistsRule = Rule::exists('certifications', 'id');

        // 管理者以外は公開済資格のみ対象とする
        if ($this->user()?->role !== UserRole::Admin) {
            $certificationExistsRule = $certificationExistsRule->where('is_published', true);
        }

        return [
            'certification_id' => ['required', 'string', $certificationExistsRule],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'certification_id.required' => '資格を選択してください',
            'certification_id.exists' => '公開中の資格を選択してください',
            'title.required' => 'タイトルを入力してください',
            'title.max' => 'タイトルは200文字以内で入力してください',
            'body.required' => '本文を入力してください',
            'body.max' => '本文は5000文字以内で入力してください',
        ];
    }
}
