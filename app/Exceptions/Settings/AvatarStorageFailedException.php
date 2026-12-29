<?php

declare(strict_types=1);

namespace App\Exceptions\Settings;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * アバター画像の保存処理に失敗した場合に throw する例外。
 *
 * 500 Internal Server Error を返し、既存アバター（DB・ファイル）を変更せずに処理を中断する。
 */
final class AvatarStorageFailedException extends HttpException
{
    public function __construct(?string $message = null, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: 500,
            message: $message ?? 'アバター画像の保存に失敗しました。',
            previous: $previous,
        );
    }
}
