<?php

declare(strict_types=1);

namespace App\Http\Requests\Plan;

use App\Http\Controllers\PlanController;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 管理者向けのプラン編集リクエスト。入力項目の検証と update 認可を行う。
 *
 * @see PlanController::update()
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');

        if (! $plan instanceof Plan) {
            return false;
        }

        return $this->user()?->can('update', $plan) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'default_meeting_quota' => ['required', 'integer', 'min:0', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'プラン名は必須です',
            'name.max' => 'プラン名は100文字以内で入力してください',
            'description.max' => '説明は2000文字以内で入力してください',
            'duration_days.required' => '受講期間(日)は必須です',
            'duration_days.integer' => '受講期間(日)は整数で入力してください',
            'duration_days.min' => '受講期間(日)は1〜3650の整数で入力してください',
            'duration_days.max' => '受講期間(日)は1〜3650の整数で入力してください',
            'default_meeting_quota.required' => '初期付与面談回数は必須です',
            'default_meeting_quota.integer' => '初期付与面談回数は整数で入力してください',
            'default_meeting_quota.min' => '初期付与面談回数は0〜1000の整数で入力してください',
            'default_meeting_quota.max' => '初期付与面談回数は0〜1000の整数で入力してください',
            'sort_order.integer' => '並び順は整数で入力してください',
            'sort_order.min' => '並び順は0以上の整数で入力してください',
        ];
    }
}
