<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameProcessRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Table\GameProcessTable;

/**
 * Строки process. Лист не пишет.
 */
final class GameProcessRepository
{
    private readonly IOpenedRecords $processRecords;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(ISmartTableGateway $smartTableGateway)
    {
        $this->processRecords = $smartTableGateway->open(GameProcessTable::class)->records();
    }

    /**
     * Вставляет open.
     *
     * @param int $sessionId Сессия.
     * @param int|null $battleId Бой или null.
     * @param string $participantType Тип character или npc.
     * @param int $participantId Участник.
     * @param array<string, mixed> $state Поля процесса.
     *
     * @return GameProcessRecord Строка.
     *
     * @throws GameInvalidException Если поле.
     * @throws GameNotFoundException Если строки нет после вставки.
     */
    public function add(
        int $sessionId,
        ?int $battleId,
        string $participantType,
        int $participantId,
        array $state = [],
    ): GameProcessRecord {
        try {
            $processId = $this->processRecords->add(
                $this->fields($sessionId, $battleId, $participantType, $participantId, $state),
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('Game process field is invalid', $exception);
        }

        return $this->getById($processId);
    }

    /**
     * Строка по id.
     *
     * @param int $processId Process.
     *
     * @return GameProcessRecord Строка.
     *
     * @throws GameNotFoundException Если нет.
     * @throws GameInvalidException Если строка битая.
     */
    public function getById(int $processId): GameProcessRecord
    {
        $row = $this->processRecords->getById($processId);
        if ($row === null) {
            throw new GameNotFoundException('Game process was not found');
        }

        return GameProcessRecord::fromNormalized($row);
    }

    /**
     * Открытая строка процесса участника в бою.
     *
     * @param int $battleId Бой.
     * @param string $participantType Тип character или npc.
     * @param int $participantId Участник.
     *
     * @return GameProcessRecord|null Строка или null.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function findOpenForActor(int $battleId, string $participantType, int $participantId): ?GameProcessRecord
    {
        $filter = new FilterGroup('AND', [
            new FilterCondition('battle_id', '=', $battleId),
            new FilterCondition('participant_type', '=', $participantType),
            new FilterCondition('participant_id', '=', $participantId),
            new FilterCondition('status', '=', 'open'),
        ]);
        $result = $this->processRecords->getList(new ListQuery(
            $filter,
            ['id' => 'ASC'],
            1,
            0,
            false,
            null,
        ));
        $row = $result->rows()[0] ?? null;

        return is_array($row) ? GameProcessRecord::fromNormalized($row) : null;
    }

    /**
     * Открытые строки процессов боя без привязки к актору.
     *
     * @param int $battleId Бой.
     *
     * @return array<int, GameProcessRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function findOpenForBattle(int $battleId): array
    {
        return $this->findOpen([
            new FilterCondition('battle_id', '=', $battleId),
        ]);
    }

    /**
     * Открытые строки персонажа сессии.
     *
     * @param int $sessionId Сессия.
     * @param int $characterId Персонаж.
     *
     * @return array<int, GameProcessRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function findOpenForCharacter(int $sessionId, int $characterId): array
    {
        return $this->findOpen([
            new FilterCondition('session_id', '=', $sessionId),
            new FilterCondition('participant_type', '=', 'character'),
            new FilterCondition('participant_id', '=', $characterId),
        ]);
    }

    /**
     * Открытые строки сессии без привязки к участнику.
     *
     * @param int $sessionId Сессия.
     *
     * @return array<int, GameProcessRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function findOpenForSession(int $sessionId): array
    {
        return $this->findOpen([
            new FilterCondition('session_id', '=', $sessionId),
        ]);
    }

    /**
     * Открытые строки по условиям сверх статуса.
     *
     * @param list<FilterCondition> $conditions Условия.
     *
     * @return array<int, GameProcessRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function findOpen(array $conditions): array
    {
        $filter = new FilterGroup('AND', [
            new FilterCondition('status', '=', 'open'),
            ...$conditions,
        ]);
        $result = $this->processRecords->getList(new ListQuery(
            $filter,
            ['id' => 'ASC'],
            100,
            0,
            false,
            null,
        ));

        $rows = [];
        foreach ($result->rows() as $row) {
            $rows[] = GameProcessRecord::fromNormalized($row);
        }

        return $rows;
    }

    /**
     * Пишет поля процесса.
     *
     * @param int $processId Process.
     * @param array<string, mixed> $fields Колонки.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле.
     */
    public function updateState(int $processId, array $fields): void
    {
        $this->update($processId, $fields);
    }

    /**
     * Гасит open персонажа одной сессии.
     *
     * @param int|null $sessionId Сессия или null.
     * @param int $characterId Персонаж.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForCharacter(?int $sessionId, int $characterId): void
    {
        if ($sessionId === null) {
            return;
        }

        $this->cancelOpen([
            new FilterCondition('session_id', '=', $sessionId),
            new FilterCondition('participant_type', '=', 'character'),
            new FilterCondition('participant_id', '=', $characterId),
        ]);
    }

    /**
     * Гасит open одного боя.
     *
     * @param int $battleId Бой.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForBattle(int $battleId): void
    {
        $this->cancelOpen([
            new FilterCondition('battle_id', '=', $battleId),
        ]);
    }

    /**
     * Гасит оставшиеся open сессии.
     *
     * @param int $sessionId Сессия.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForSession(int $sessionId): void
    {
        $this->cancelOpen([
            new FilterCondition('session_id', '=', $sessionId),
        ]);
    }

    /**
     * Поля вставки open.
     *
     * @param int $sessionId Сессия.
     * @param int|null $battleId Бой или null.
     * @param string $participantType Тип character или npc.
     * @param int $participantId Участник.
     * @param array<string, mixed> $state Поля процесса.
     *
     * @return array<string, mixed> Поля.
     */
    private function fields(
        int $sessionId,
        ?int $battleId,
        string $participantType,
        int $participantId,
        array $state,
    ): array {
        $fields = [
            'session_id' => $sessionId,
            'participant_type' => $participantType,
            'participant_id' => $participantId,
            'status' => 'open',
        ];
        if ($battleId !== null) {
            $fields['battle_id'] = $battleId;
        }

        return $this->stateFields($fields, $state);
    }

    /**
     * Добавляет поля состояния процесса.
     *
     * @param array<string, mixed> $fields Поля вставки.
     * @param array<string, mixed> $state Поля процесса.
     *
     * @return array<string, mixed> Поля.
     */
    private function stateFields(array $fields, array $state): array
    {
        foreach (
            [
                'process_rule_code',
                'current_step_code',
                'step_status',
                'counters',
                'weapon_use_counts',
                'last_target_type',
                'last_target_id',
            ] as $name
        ) {
            if (array_key_exists($name, $state)) {
                $fields[$name] = $state[$name];
            }
        }

        return $fields;
    }

    /**
     * Переводит найденные open в cancelled.
     *
     * @param list<FilterCondition> $conditions Условия сверх статуса.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    private function cancelOpen(array $conditions): void
    {
        $filter = new FilterGroup('AND', [
            new FilterCondition('status', '=', 'open'),
            ...$conditions,
        ]);
        foreach ($this->ids($filter) as $processId) {
            $this->update($processId, ['status' => 'cancelled']);
        }
    }

    /**
     * Id выборки.
     *
     * @param FilterGroup $filter Фильтр.
     *
     * @return list<int> Id.
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function ids(FilterGroup $filter): array
    {
        $result = $this->processRecords->getList(new ListQuery(
            $filter,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
        $ids = [];
        foreach ($result->rows() as $row) {
            $id = $row['id'] ?? null;
            if (!is_int($id)) {
                throw new GameInvalidException('Game process row is invalid');
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Пишет поля.
     *
     * @param int $processId Id.
     * @param array<string, mixed> $fields Колонки.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле.
     */
    private function update(int $processId, array $fields): void
    {
        try {
            $this->processRecords->update($processId, $fields);
        } catch (RowNotFoundException $exception) {
            throw new GameNotFoundException('Game process was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('Game process field is invalid', $exception);
        }
    }
}
