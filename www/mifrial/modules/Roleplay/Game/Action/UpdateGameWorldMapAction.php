<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\UpdateGameWorldMapInput;
use Mifrial\Roleplay\Game\Service\GameMapHttp;

/**
 * Меняет карту игры.
 */
final class UpdateGameWorldMapAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameMapHttp $mapHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameMapHttp $mapHttp,
    ) {
    }

    /**
     * Меняет карту.
     *
     * @param UpdateGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function handle(UpdateGameWorldMapInput $input): array
    {
        return $this->mapHttp->update($input);
    }
}
