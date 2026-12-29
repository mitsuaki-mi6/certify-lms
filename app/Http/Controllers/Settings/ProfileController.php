<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateProfileRequest;
use App\UseCases\Settings\UpdateProfileAction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 設定・プロフィール画面の表示およびプロフィール更新を行う Controller。
 *
 * 全ロール（受講生・コーチ・管理者・修了済受講生）が本人の情報を参照・更新できる。
 */
class ProfileController extends Controller
{
    // 設定・プロフィール画面表示
    public function edit(Request $request): View
    {
        $tab = $request->query('tab', 'profile');
        $activeTab = in_array($tab, ['profile', 'password'], true) ? $tab : 'profile';

        return view('settings.profile', [
            'user' => $request->user(),
            'activeTab' => $activeTab,
        ]);
    }

    // プロフィール更新（DB保存）
    public function update(UpdateProfileRequest $request, UpdateProfileAction $action): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $action($user, $validated);

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'profile'])
            ->with('success', 'プロフィールを更新しました。');
    }
}
