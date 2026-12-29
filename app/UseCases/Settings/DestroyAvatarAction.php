<?php

declare(strict_types=1);

namespace App\UseCases\Settings;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * アバター画像を削除し、ユーザーの avatar_url を NULL に戻す Action。
 *
 * ストレージ上の削除失敗やファイル未存在でもエラーにせず正常終了する。
 */
final class DestroyAvatarAction
{
    private const DISK = 'public';

    public function __invoke(User $user): User
    {
        $previousPath = $user->avatar_url;

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'avatar_url' => null,
            ])->save();
        });

        if (is_string($previousPath) && $previousPath !== '') {
            $diskPath = self::toDiskPath($previousPath);

            if ($diskPath !== '') {
                try {
                    Storage::disk(self::DISK)->delete($diskPath);
                } catch (Throwable $e) {
                    Log::warning('Failed to delete avatar file on destroy.', [
                        'user_id' => $user->id,
                        'path' => $previousPath,
                        'exception' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $user;
    }

    private static function toDiskPath(string $path): string
    {
        $trimmed = ltrim($path, '/');

        if (str_starts_with($trimmed, 'storage/')) {
            return substr($trimmed, strlen('storage/'));
        }

        return $trimmed;
    }
}
