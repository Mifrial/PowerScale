<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `standee.replaceFrame`.
 */
final class ReplaceStandeeFrameInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param string $filePublicId Новый файл.
     * @param OptionalInt $offsetX Свой сдвиг.
     * @param OptionalInt $offsetY Свой сдвиг.
     * @param OptionalInt $scale Свой масштаб.
     * @param OptionalArray $meta Данные сборки.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly string $view,
        public readonly string $filePublicId,
        public readonly OptionalInt $offsetX,
        public readonly OptionalInt $offsetY,
        public readonly OptionalInt $scale,
        public readonly OptionalArray $meta,
    ) {
    }
}
