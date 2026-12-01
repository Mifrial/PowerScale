<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `map.saveLibrary`: настройки библиотеки.
 */
final class SaveMapLibraryInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     * @param OptionalInt $ownerId Владелец библиотеки или своя.
     *
     * @return void
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly string $visibility,
        public readonly OptionalInt $ownerId,
    ) {
    }
}
