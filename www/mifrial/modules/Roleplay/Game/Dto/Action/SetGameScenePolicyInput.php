<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetPolicy.
 */
final class SetGameScenePolicyInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $policy Новая политика: freeform или assisted.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly string $policy,
    ) {
    }
}
