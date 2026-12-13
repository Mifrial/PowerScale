<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalBool;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `standee.update`.
 */
final class UpdateStandeeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Набор.
     * @param OptionalString $title Название.
     * @param OptionalInt $sortOrder Порядок.
     * @param OptionalBool $isActive Можно рисовать.
     * @param OptionalBool $isListed Показывать в выборе.
     * @param OptionalInt $canvasWidth Ширина холста.
     * @param OptionalInt $canvasHeight Высота холста.
     * @param OptionalInt $anchorX Якорь по X.
     * @param OptionalInt $anchorY Якорь по Y.
     * @param OptionalInt $designHeight Высота спрайта.
     * @param OptionalInt $offsetX Сдвиг набора.
     * @param OptionalInt $offsetY Сдвиг набора.
     * @param OptionalInt $scale Масштаб.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly OptionalString $title,
        public readonly OptionalInt $sortOrder,
        public readonly OptionalBool $isActive,
        public readonly OptionalBool $isListed,
        public readonly OptionalInt $canvasWidth,
        public readonly OptionalInt $canvasHeight,
        public readonly OptionalInt $anchorX,
        public readonly OptionalInt $anchorY,
        public readonly OptionalInt $designHeight,
        public readonly OptionalInt $offsetX,
        public readonly OptionalInt $offsetY,
        public readonly OptionalInt $scale,
    ) {
    }
}
