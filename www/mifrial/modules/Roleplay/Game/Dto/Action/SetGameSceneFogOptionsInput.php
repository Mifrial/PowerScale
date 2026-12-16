<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetFogOptions.
 */
final class SetGameSceneFogOptionsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param bool $fogEnabled Включить туман.
     * @param bool $fogUnknownZone Скрывать неизвестную зону.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly bool $fogEnabled,
        public readonly bool $fogUnknownZone,
    ) {
    }
}
