<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetRoster.
 */
final class SetGameSceneRosterInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<mixed> $roster Пары `kind` + `id`.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly array $roster,
    ) {
    }
}
