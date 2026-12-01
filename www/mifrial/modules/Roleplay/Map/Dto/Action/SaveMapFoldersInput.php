<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `map.saveFolders`: полная замена дерева папок библиотеки.
 */
final class SaveMapFoldersInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param array<mixed> $folders Узлы дерева.
     * @param OptionalInt $ownerId Владелец библиотеки или своя.
     *
     * @return void
     */
    public function __construct(
        public readonly array $folders,
        public readonly OptionalInt $ownerId,
    ) {
    }
}
