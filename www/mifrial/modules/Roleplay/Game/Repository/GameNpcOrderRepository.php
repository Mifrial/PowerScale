<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Table\GameNpcTable;

/**
 * Запись порядка NPC: позиции — метаданные, версию листа не трогаем.
 */
final class GameNpcOrderRepository
{
    private readonly IOpenedRecords $npcRecords;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
        $this->npcRecords = $smartTableGateway->open(GameNpcTable::class)->records();
    }

    /**
     * Перезаписывает порядок NPC: позиции — `id NPC => sort_order`.
     *
     * @param array<int, int> $positions Новые позиции.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле некорректно.
     */
    public function setSortOrders(array $positions): void
    {
        $this->smartTableGateway->transaction(function () use ($positions): void {
            foreach ($positions as $npcId => $sortOrder) {
                try {
                    $this->npcRecords->update($npcId, ['sort_order' => $sortOrder]);
                } catch (
                    FieldRequiredException
                    | FieldInvalidException
                    | MapInvalidException
                    | RowWriteFailedException $exception
                ) {
                    throw new GameInvalidException('NPC sort order is invalid', $exception);
                }
            }
        });
    }
}
