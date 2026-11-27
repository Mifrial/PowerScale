<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\Action\CreateGameNpcInput;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;

/**
 * Создание NPC с проверкой кода папки до записи.
 */
final class GameNpcCreateHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param GameNpcHttp $npcHttp Создание NPC.
     * @param GameNpcFolders $folders Папки игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcHttp $npcHttp,
        private readonly GameNpcFolders $folders,
    ) {
    }

    /**
     * Создаёт NPC в указанной папке.
     *
     * @param CreateGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws ActionException AUTH или INVALID_PARAMS.
     * @throws GameInvalidException Если completed.
     * @throws GameNotFoundException Если нет права или игры.
     */
    public function create(CreateGameNpcInput $input): array
    {
        $this->folders->assertCode($input->gameId, $input->folderCode);

        return $this->npcHttp->create($input);
    }
}
