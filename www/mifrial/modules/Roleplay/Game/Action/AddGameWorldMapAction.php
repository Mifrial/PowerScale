<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\AddGameWorldMapInput;
use Mifrial\Roleplay\Game\Service\GameMapHttp;

/**
 * Добавляет карту в игру.
 */
final class AddGameWorldMapAction implements IActionHandler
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
     * Добавляет карту.
     *
     * @param AddGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function handle(AddGameWorldMapInput $input): array
    {
        return $this->mapHttp->add($input);
    }
}
