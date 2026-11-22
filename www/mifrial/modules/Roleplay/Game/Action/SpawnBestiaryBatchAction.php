<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SpawnBestiaryInput;
use Mifrial\Roleplay\Game\Service\GameBestiarySpawnHttp;

/**
 * HTTP-обработчик `game.spawnBestiary`.
 */
final class SpawnBestiaryBatchAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameBestiarySpawnHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBestiarySpawnHttp $service,
    ) {
    }

    /**
     * Создаёт пачку экземпляров существа.
     *
     * @param SpawnBestiaryInput $input JSON.
     *
     * @return array<string, mixed> npcIds, creatureId, batchId.
     *
     * @throws ActionException Если вход, права или лист не годятся.
     */
    public function handle(SpawnBestiaryInput $input): array
    {
        return $this->service->spawn($input);
    }
}
