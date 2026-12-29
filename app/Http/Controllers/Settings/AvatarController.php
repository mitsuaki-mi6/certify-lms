<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreAvatarRequest;
use App\UseCases\Settings\DestroyAvatarAction;
use App\UseCases\Settings\StoreAvatarAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * アバター画像のアップロード・削除を行う Controller。
 */
class AvatarController extends Controller
{
    // アバター画像アップロード
    public function store(StoreAvatarRequest $request, StoreAvatarAction $action): RedirectResponse
    {
        $user = $request->user();
        $file = $request->file('avatar');

        $action($user, $file);

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'profile'])
            ->with('success', 'アバター画像を更新しました。');
    }

    // アバター画像削除
    public function destroy(Request $request, DestroyAvatarAction $action): RedirectResponse
    {
        $user = $request->user();

        $action($user);

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'profile'])
            ->with('success', 'アバター画像を削除しました。');
    }
}
