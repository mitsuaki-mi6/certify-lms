<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * アバター画像のアップロードを検証する FormRequest。
 *
 * PNG / JPEG / WebP 形式およびファイルサイズ上限（2048KB）を検証する。
 */
class StoreAvatarRequest extends FormRequest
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
            'avatar' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => '画像ファイルを選択してください',
            'avatar.image' => 'PNG / JPEG / WebP のいずれかでアップロードしてください',
            'avatar.mimes' => 'PNG / JPEG / WebP のいずれかでアップロードしてください',
            'avatar.max' => 'ファイルサイズは 2 MB 以下にしてください',
        ];
    }
}
