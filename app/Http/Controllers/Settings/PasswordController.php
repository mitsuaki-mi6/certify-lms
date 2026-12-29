<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * パスワード変更を行う Controller。
 *
 * 既存の Fortify UpdatesUserPasswords（UpdateUserPassword）を流用する。
 */
class PasswordController extends Controller
{
    // パスワード更新
    public function update(Request $request, UpdatesUserPasswords $updater, StatefulGuard $guard): RedirectResponse
    {
        $user = $request->user();

        try {
            $updater->update($user, $request->all());
        } catch (ValidationException $e) {
            return redirect()
                ->route('settings.profile.edit', ['tab' => 'password'])
                ->withErrors($e->validator, 'updatePassword')
                ->withInput();
        }

        // リダイレクト先をパスワードタブに固定
        return redirect()
            ->route('settings.profile.edit', ['tab' => 'password'])
            ->with('success', 'パスワードを更新しました。');
    }
}
