<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `map.moveToFolder`: перенос карты в папку библиотеки.
 */
final class MoveMapToFolderInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Карта.
     * @param string $folderCode Код папки или '' для корня.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $folderCode,
    ) {
    }
}
