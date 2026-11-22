<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Строки `game_bestiary_pack`: подключённые к игре вариации паков.
 */
final class GameBestiaryPackRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки подключений.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
    ) {
    }

    /**
     * Идемпотентно подключает вариацию.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     *
     * @return void
     */
    public function attach(int $gameId, int $variationId): void
    {
        if ($this->has($gameId, $variationId)) {
            return;
        }

        $this->records->add(['game_id' => $gameId, 'variation_id' => $variationId]);
    }

    /**
     * Отключает вариацию.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     *
     * @return void
     */
    public function detach(int $gameId, int $variationId): void
    {
        try {
            $row = $this->records->getFirst(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('game_id', '=', $gameId),
                    new FilterCondition('variation_id', '=', $variationId),
                ]),
                ['id' => 'ASC'],
                1,
                0,
                false,
                null,
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException(
                'Bestiary pack query is invalid',
                $exception,
            );
        }

        if ($row === null || !isset($row['id']) || !is_int($row['id'])) {
            return;
        }

        $this->records->delete($row['id']);
    }

    /**
     * Подключена ли вариация к игре.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     *
     * @return bool true, если подключена.
     */
    public function has(int $gameId, int $variationId): bool
    {
        return $this->find($gameId, $variationId) !== null;
    }

    /**
     * Id подключённых вариаций.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, int> Id.
     */
    public function variationIdsForGame(int $gameId): array
    {
        $rows = $this->listRows($gameId);

        return array_map(
            static fn (array $row): int => (int) $row['variation_id'],
            $rows,
        );
    }

    /**
     * Строки подключений игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    public function listForGame(int $gameId): array
    {
        return $this->listRows($gameId);
    }

    /**
     * Одна строка подключения.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     *
     * @return array<string, mixed>|null Строка или null.
     */
    private function find(int $gameId, int $variationId): ?array
    {
        try {
            return $this->records->getFirst(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('game_id', '=', $gameId),
                    new FilterCondition('variation_id', '=', $variationId),
                ]),
                ['id' => 'ASC'],
                1,
                0,
                false,
                null,
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException(
                'Bestiary pack query is invalid',
                $exception,
            );
        }
    }

    /**
     * Все строки подключений игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function listRows(int $gameId): array
    {
        try {
            return $this->records->getList(new ListQuery(
                new FilterGroup('AND', [new FilterCondition('game_id', '=', $gameId)]),
                ['id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                null,
            ))->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException(
                'Bestiary pack query is invalid',
                $exception,
            );
        }
    }
}
