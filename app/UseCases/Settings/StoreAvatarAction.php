<?php

declare(strict_types=1);

namespace App\UseCases\Settings;

use App\Exceptions\Settings\AvatarStorageFailedException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * アバター画像を保存し、ユーザーの avatar_url を更新する Action。
 *
 * 新規保存に失敗した場合は AvatarStorageFailedException を throw し、既存画像・DB は変更しない。
 * 保存成功後は旧画像をベストエフォートで削除する。
 */
final class StoreAvatarAction
{
    private const DISK = 'public';

    private const DIRECTORY = 'avatars';

    private const PUBLIC_PREFIX = '/storage/';

    public function __invoke(User $user, UploadedFile $file): User
    {
        $previousPath = $user->avatar_url;

        try {
            $storedPath = Storage::disk(self::DISK)->putFile(self::DIRECTORY, $file);
        } catch (Throwable $e) {
            throw new AvatarStorageFailedException(previous: $e);
        }

        if (! is_string($storedPath) || $storedPath === '') {
            throw new AvatarStorageFailedException;
        }

        $avatarUrl = self::PUBLIC_PREFIX.ltrim($storedPath, '/');

        try {
            DB::transaction(function () use ($user, $avatarUrl): void {
                $user->forceFill([
                    'avatar_url' => $avatarUrl,
                ])->save();
            });
        } catch (Throwable $e) {
            // DB 更新失敗時は保存した新ファイルを掃除してロールバック相当にする
            $this->deleteQuietly($storedPath, $user->id);
            throw new AvatarStorageFailedException(previous: $e);
        }

        if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $avatarUrl) {
            $previousDiskPath = self::toDiskPath($previousPath);
            $currentDiskPath = self::toDiskPath($storedPath);

            if ($previousDiskPath !== '' && $previousDiskPath !== $currentDiskPath) {
                $this->deleteQuietly($previousDiskPath, $user->id);
            }
        }

        return $user;
    }

    private function deleteQuietly(string $path, int|string $userId): void
    {
        try {
            Storage::disk(self::DISK)->delete($path);
        } catch (Throwable $e) {
            Log::warning('Failed to delete avatar file.', [
                'user_id' => $userId,
                'path' => $path,
                'exception' => $e->getMessage(),
            ]);
        }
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
