<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `asset.replaceFile`.
 */
final class ReplaceAssetFileInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Ассет.
     * @param string $filePublicId Новый оригинал картинки.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $filePublicId,
    ) {
    }
}
