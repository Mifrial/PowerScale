<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameWorldMapListInput;
use Mifrial\Roleplay\Game\Service\GameMapHttp;

/**
 * Список карт игры.
 */
final class GetGameWorldMapListAction implements IActionHandler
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
     * Читает список.
     *
     * @param GetGameWorldMapListInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function handle(GetGameWorldMapListInput $input): array
    {
        return $this->mapHttp->list($input);
    }
}
