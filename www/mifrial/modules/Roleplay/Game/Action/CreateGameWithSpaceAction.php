<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\CreateGameWithSpaceInput;
use Mifrial\Roleplay\Game\Service\GameSpaceFork;

/**
 * Создание игры в собственном наследнике правил.
 */
final class CreateGameWithSpaceAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameSpaceFork $gameSpaceFork Сценарий форка.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSpaceFork $gameSpaceFork,
    ) {
    }

    /**
     * Форкит мир и пишет игру.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     *
     * @return array<string, mixed> Карточка.
     */
    public function handle(CreateGameWithSpaceInput $input): array
    {
        return $this->gameSpaceFork->create($input);
    }
}
