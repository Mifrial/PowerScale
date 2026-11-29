<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetGridOptions.
 */
final class SetGameSceneGridOptionsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param bool $showGrid Показывать сетку.
     * @param bool $snapToGrid Привязка фигур к сетке.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly bool $showGrid,
        public readonly bool $snapToGrid,
    ) {
    }
}
