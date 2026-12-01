<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalBool;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `map.getLibrary`: библиотека и её дерево папок.
 */
final class GetMapLibraryInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param OptionalInt $ownerId Владелец библиотеки или своя.
     * @param OptionalString $q Подстрока имени для счётчиков.
     * @param OptionalBool $isArchived Считать архивные карты.
     *
     * @return void
     */
    public function __construct(
        public readonly OptionalInt $ownerId,
        public readonly OptionalString $q,
        public readonly OptionalBool $isArchived,
    ) {
    }
}
