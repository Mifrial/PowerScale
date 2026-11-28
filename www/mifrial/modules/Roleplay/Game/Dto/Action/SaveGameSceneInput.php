<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSave.
 */
final class SaveGameSceneInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedGeometryVersion Версия, которую загрузил клиент.
     * @param array<string|int, mixed> $scene Полный снимок.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedGeometryVersion,
        public readonly array $scene,
    ) {
    }
}
