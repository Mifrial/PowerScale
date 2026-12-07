<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameWorldMapInput;
use Mifrial\Roleplay\Game\Service\GameMapHttp;

/**
 * Снимок карты игры.
 */
final class GetGameWorldMapAction implements IActionHandler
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
     * Читает снимок.
     *
     * @param GetGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Строка и снимок.
     */
    public function handle(GetGameWorldMapInput $input): array
    {
        return $this->mapHttp->get($input);
    }
}
