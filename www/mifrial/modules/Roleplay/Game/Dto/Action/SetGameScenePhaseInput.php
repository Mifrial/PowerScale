<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetPhase.
 */
final class SetGameScenePhaseInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $phase Новая фаза.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly string $phase,
    ) {
    }
}
