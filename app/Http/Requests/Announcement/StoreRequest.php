<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementTargetType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 管理者お知らせの配信登録を検証する FormRequest。
 *
 * タイトル・本文・配信対象タイプ、および対象タイプに応じた資格ID/受講生IDを検証する。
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
            'title' => ['required', 'string', 'max:200', 'not_regex:/\A[\s\p{Z}]*\z/u'],
            'body' => ['required', 'string', 'max:5000', 'not_regex:/\A[\s\p{Z}]*\z/u'],
            'target_type' => ['required', Rule::enum(AnnouncementTargetType::class)],
            'target_certification_id' => ['required_if:target_type,certification', 'nullable', 'exists:certifications,id'],
            'target_user_id' => ['required_if:target_type,user', 'nullable', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です',
            'title.max' => 'タイトルは200文字以内で入力してください',
            'title.not_regex' => 'タイトルを入力してください',
            'body.required' => '本文は必須です',
            'body.max' => '本文は5000文字以内で入力してください',
            'body.not_regex' => '本文を入力してください',
            'target_type.required' => '配信対象を正しく選択してください',
            'target_type.enum' => '配信対象を正しく選択してください',
            'target_certification_id.required_if' => '対象資格を選択してください',
            'target_certification_id.exists' => '指定された資格が見つかりません',
            'target_user_id.required_if' => '対象受講生を選択してください',
            'target_user_id.exists' => '指定された受講生が見つかりません',
        ];
    }
}
