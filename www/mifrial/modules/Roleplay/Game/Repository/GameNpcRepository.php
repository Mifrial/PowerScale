<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Exception\GameEconomyConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Table\GameNpcTable;

/**
 * Строки NPC игры.
 */
final class GameNpcRepository
{
    private readonly IOpenedRecords $npcRecords;

    private readonly IConditionalOpenedRecords $conditionalNpcRecords;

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
        $openedTable = $smartTableGateway->open(GameNpcTable::class);
        $this->npcRecords = $openedTable->records();
        $this->conditionalNpcRecords = $openedTable->conditionalRecords();
    }

    /**
     * Вставляет NPC.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $creatureId Существо-источник или null.
     * @param int|null $batchId Пачка спавна или null.
     * @param string $folderCode Папка или '' для корня.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws GameNotFoundException Если игры нет.
     * @throws GameInvalidException Если поле.
     */
    public function add(
        int $gameId,
        string $name,
        array $version,
        array $visibility,
        ?int $creatureId = null,
        ?int $batchId = null,
        string $folderCode = '',
    ): GameNpcRecord {
        return $this->getById($this->insert(
            $gameId,
            $name,
            $this->withoutProjection($version),
            $visibility,
            $creatureId,
            $batchId,
            $folderCode,
        ));
    }

    /**
     * Строка по id.
     *
     * @param int $npcId NPC.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws GameNotFoundException Если нет.
     * @throws GameInvalidException Если строка битая.
     */
    public function getById(int $npcId): GameNpcRecord
    {
        $row = $this->npcRecords->getById($npcId);
        if ($row === null) {
            throw new GameNotFoundException();
        }

        return GameNpcRecord::fromNormalized($row);
    }

    /**
     * Строки одной игры.
     *
     * @param int $gameId Игра.
     *
     * @return list<GameNpcRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function getListByGame(int $gameId): array
    {
        $result = $this->npcRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
        $records = [];
        foreach ($result->rows() as $row) {
            $records[] = GameNpcRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Сырые строки игры после курсора с фильтрами по id, имени и папкам.
     *
     * @param int $gameId Игра.
     * @param int $cursor Id последней просмотренной строки.
     * @param int $limit Размер шага чтения 1..10000.
     * @param array<int, int>|null $npcIds Допустимые id NPC или null.
     * @param string|null $nameLike Экранированный шаблон имени или null.
     * @param array<int, string>|null $folderCodes Коды папок или null без фильтра.
     *
     * @return list<GameNpcRecord> Строки по id ASC.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function getListAfter(
        int $gameId,
        int $cursor,
        int $limit,
        ?array $npcIds = null,
        ?string $nameLike = null,
        ?array $folderCodes = null,
    ): array {
        $result = $this->npcRecords->getList(new ListQuery(
            new FilterGroup('AND', $this->conditionsOf($gameId, $cursor, $npcIds, $nameLike, $folderCodes)),
            ['id' => 'ASC'],
            $limit,
            0,
            false,
            null,
        ));

        return $this->recordsOf($result);
    }

    /**
     * Число строк NPC игры (COUNT, не размер страницы).
     *
     * @param int $gameId Игра.
     *
     * @return int Число строк.
     */
    public function countByGame(int $gameId): int
    {
        $listResult = $this->npcRecords->getList(ListQuery::fromOptions([
            'filter' => ['game_id' => $gameId],
            'limit' => 1,
            'countTotal' => true,
            'select' => ['id'],
        ]));

        return (int) $listResult->total();
    }

    /**
     * id NPC игры, чьё имя содержит подстроку.
     *
     * @param int $gameId Игра.
     * @param string $nameLike Экранированный шаблон имени.
     *
     * @return array<int, int> Список id NPC.
     */
    public function npcIdsByName(int $gameId, string $nameLike): array
    {
        $result = $this->npcRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
                new FilterCondition('name', '%', $nameLike),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['id'],
        ));

        $ids = [];
        foreach ($result->rows() as $row) {
            if (is_int($row['id'] ?? null)) {
                $ids[] = $row['id'];
            }
        }

        return $ids;
    }

    /**
     * Пишет лист и увеличивает CAS.
     *
     * @param GameNpcRecord $record Текущая строка.
     * @param string $name Имя.
     * @param array<string, mixed> $version Новый лист.
     * @param array<string, mixed> $visibility Видимость.
     *
     * @return GameNpcRecord После записи.
     *
     * @throws GameInvalidException Если поле.
     * @throws GameNotFoundException Если строки нет.
     */
    public function save(GameNpcRecord $record, string $name, array $version, array $visibility): GameNpcRecord
    {
        $version = $this->withoutProjection($version);

        try {
            $updated = $this->conditionalNpcRecords->updateConditional(
                $record->getId(),
                new ConditionalCas('actual_version', $record->getActualVersion()),
                [
                    'name' => $name,
                    'version' => $version,
                    'visibility' => $visibility,
                ],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC field is invalid', $exception);
        }

        if (!$updated) {
            return $this->conflictAfterCas($record->getId());
        }

        return $this->getById($record->getId());
    }

    /**
     * Пишет лист, если actual_version совпал.
     *
     * @param int $npcId NPC.
     * @param array<string, mixed> $version Новый лист.
     * @param int $expectedActualVersion Текущий счётчик.
     *
     * @return GameNpcRecord После записи.
     *
     * @throws GameEconomyConflictException Если версия другая.
     * @throws GameInvalidException Если поле.
     * @throws GameNotFoundException Если строки нет.
     */
    public function replaceVersion(int $npcId, array $version, int $expectedActualVersion): GameNpcRecord
    {
        $version = $this->withoutProjection($version);

        try {
            $updated = $this->conditionalNpcRecords->updateConditional(
                $npcId,
                new ConditionalCas('actual_version', $expectedActualVersion),
                ['version' => $version],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC field is invalid', $exception);
        }

        if ($updated) {
            return $this->getById($npcId);
        }

        return $this->conflictAfterCas($npcId);
    }

    /**
     * Меняет папку NPC, если actual_version совпал.
     *
     * @param int $npcId NPC.
     * @param string $folderCode Новая папка или '' для корня.
     * @param int $expectedActualVersion Ожидаемый счётчик.
     *
     * @return GameNpcRecord После записи.
     *
     * @throws GameEconomyConflictException Если версия другая.
     * @throws GameInvalidException Если поле.
     * @throws GameNotFoundException Если строки нет.
     */
    public function setFolder(int $npcId, string $folderCode, int $expectedActualVersion): GameNpcRecord
    {
        try {
            $updated = $this->conditionalNpcRecords->updateConditional(
                $npcId,
                new ConditionalCas('actual_version', $expectedActualVersion),
                ['folder_code' => $folderCode],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC field is invalid', $exception);
        }

        if (!$updated) {
            return $this->conflictAfterCas($npcId);
        }

        return $this->getById($npcId);
    }

    /**
     * Вставляет строку NPC и возвращает id.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $creatureId Существо-источник или null.
     * @param int|null $batchId Пачка спавна или null.
     * @param string $folderCode Папка или '' для корня.
     *
     * @return int Id строки.
     *
     * @throws GameNotFoundException Если игры нет.
     * @throws GameInvalidException Если поле.
     */
    private function insert(
        int $gameId,
        string $name,
        array $version,
        array $visibility,
        ?int $creatureId,
        ?int $batchId,
        string $folderCode,
    ): int {
        $row = $this->rowOf($gameId, $name, $version, $visibility, $creatureId, $batchId, $folderCode);
        try {
            return $this->npcRecords->add($row);
        } catch (ReferenceConstraintException $exception) {
            throw new GameNotFoundException('Game was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC field is invalid', $exception);
        }
    }

    /**
     * Строка вставки NPC.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $creatureId Существо-источник или null.
     * @param int|null $batchId Пачка спавна или null.
     * @param string $folderCode Папка или '' для корня.
     *
     * @return array<string, mixed> Колонки.
     */
    private function rowOf(
        int $gameId,
        string $name,
        array $version,
        array $visibility,
        ?int $creatureId,
        ?int $batchId,
        string $folderCode,
    ): array {
        return [
            'game_id' => $gameId,
            'name' => $name,
            'version' => $version,
            'actual_version' => 1,
            'visibility' => $visibility,
            'creature_id' => $creatureId,
            'batch_id' => $batchId,
            'folder_code' => $folderCode,
            'sort_order' => 0,
        ];
    }

    /**
     * Убирает проекцию состояний из листа перед записью.
     *
     * @param array<string, mixed> $version Лист.
     *
     * @return array<string, mixed> Лист без projections.
     */
    private function withoutProjection(array $version): array
    {
        if (is_array($version['sheet'] ?? null)) {
            $version['sheet'] = StateEffectiveFields::withoutProjection($version['sheet']);
        }

        return $version;
    }

    /**
     * Строит условия выборки после курсора.
     *
     * @param int $gameId Игра.
     * @param int $cursor Id последней просмотренной строки.
     * @param array<int, int>|null $npcIds Допустимые id NPC или null.
     * @param string|null $nameLike Экранированный шаблон имени или null.
     * @param array<int, string>|null $folderCodes Коды папок или null без фильтра.
     *
     * @return array<int, FilterCondition> Условия.
     */
    private function conditionsOf(
        int $gameId,
        int $cursor,
        ?array $npcIds,
        ?string $nameLike,
        ?array $folderCodes,
    ): array {
        $conditions = [
            new FilterCondition('game_id', '=', $gameId),
        ];
        if ($cursor > 0) {
            $conditions[] = new FilterCondition('id', '>', $cursor);
        }

        if ($npcIds !== null && $npcIds !== []) {
            $conditions[] = new FilterCondition('id', '=', array_values($npcIds));
        }

        if ($nameLike !== null) {
            $conditions[] = new FilterCondition('name', '%', $nameLike);
        }

        if ($folderCodes !== null && $folderCodes !== []) {
            $conditions[] = new FilterCondition('folder_code', '=', array_values($folderCodes));
        }

        return $conditions;
    }

    /**
     * Разворачивает результат выборки в записи NPC.
     *
     * @param ListResult $result Результат.
     *
     * @return array<int, GameNpcRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function recordsOf(ListResult $result): array
    {
        $records = [];
        foreach ($result->rows() as $row) {
            $records[] = GameNpcRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Преобразует failed CAS NPC в not-found или economy conflict.
     *
     * @param int $npcId NPC.
     *
     * @return never Не возвращает управление.
     *
     * @throws GameEconomyConflictException Если строка существует.
     * @throws GameNotFoundException Если строки нет.
     */
    private function conflictAfterCas(int $npcId): never
    {
        $row = $this->conditionalNpcRecords->getCurrentById($npcId);
        if ($row === null) {
            throw new GameNotFoundException('Game NPC was not found');
        }

        $version = $row['version'] ?? [];
        $version = is_array($version) ? $version : [];
        $choices = $version['choices'] ?? [];
        $sheet = $version['sheet'] ?? [];

        throw new GameEconomyConflictException(
            (int) $row['actual_version'],
            currentSheet: [
                'choices' => is_array($choices) ? $choices : [],
                'sheet' => is_array($sheet) ? $sheet : [],
            ],
        );
    }
}
