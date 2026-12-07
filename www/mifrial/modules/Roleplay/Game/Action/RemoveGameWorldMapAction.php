<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\RemoveGameWorldMapInput;
use Mifrial\Roleplay\Game\Service\GameMapHttp;

/**
 * Убирает карту из игры.
 */
final class RemoveGameWorldMapAction implements IActionHandler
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
     * Убирает карту.
     *
     * @param RemoveGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function handle(RemoveGameWorldMapInput $input): array
    {
        return $this->mapHttp->remove($input);
    }
}
