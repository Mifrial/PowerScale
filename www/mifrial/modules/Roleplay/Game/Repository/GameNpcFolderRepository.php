<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderRecord;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderValues;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Table\GameNpcFolderTable;
use Mifrial\Roleplay\Game\Table\GameNpcTable;

/**
 * Дерево папок NPC. Замена дерева обнуляет folder_code исчезнувших папок.
 */
final class GameNpcFolderRepository
{
    private readonly IOpenedRecords $folderRecords;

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
        $this->folderRecords = $smartTableGateway->open(GameNpcFolderTable::class)->records();
        $this->npcRecords = $smartTableGateway->open(GameNpcTable::class)->records();
    }

    /**
     * Папки игры в порядке дерева.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameNpcFolderRecord> Папки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function getListByGame(int $gameId): array
    {
        try {
            $rows = $this->folderRecords->getList(new ListQuery(
                new FilterGroup('AND', [new FilterCondition('game_id', '=', $gameId)]),
                ['sort_order' => 'ASC', 'id' => 'ASC'],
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
            throw new GameInvalidException('NPC folder query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): GameNpcFolderRecord => GameNpcFolderRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Коды папок игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, string> Коды.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function codesForGame(int $gameId): array
    {
        return array_map(
            static fn (GameNpcFolderRecord $folder): string => $folder->getCode(),
            $this->getListByGame($gameId),
        );
    }

    /**
     * Атомарно заменяет дерево папок; обнуляет ссылки на исчезнувшие коды.
     *
     * @param int $gameId Игра.
     * @param array<int, GameNpcFolderValues> $folders Новое дерево.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле/batch недопустимо.
     */
    public function replaceTree(int $gameId, array $folders): void
    {
        $oldCodes = $this->codesForGame($gameId);
        $newCodes = array_map(static fn (GameNpcFolderValues $f): string => $f->code, $folders);

        $this->deleteTree($gameId);
        $this->addTree($gameId, $folders);
        $this->clearFolderCodes($gameId, array_values(array_diff($oldCodes, $newCodes)));
    }

    /**
     * Проверяет, что все коды принадлежат игре ('' — корень).
     *
     * @param int $gameId Игра.
     * @param array<int, string> $codes Коды.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS, если код неизвестен.
     * @throws GameInvalidException Если строка битая.
     */
    public function assertCodes(int $gameId, array $codes): void
    {
        $known = array_merge([''], $this->codesForGame($gameId));
        foreach ($codes as $code) {
            if (!in_array($code, $known, true)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folderCode');
            }
        }
    }

    /**
     * Добавляет узел, если код ещё не занят в игре.
     *
     * @param int $gameId Игра.
     * @param GameNpcFolderValues $folder Узел.
     *
     * @return bool true, если узел добавлен.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function addIfAbsent(int $gameId, GameNpcFolderValues $folder): bool
    {
        if (in_array($folder->code, $this->codesForGame($gameId), true)) {
            return false;
        }

        $this->addTree($gameId, [$folder]);

        return true;
    }

    /**
     * Обнуляет folder_code NPC для исчезнувших папок.
     *
     * @param int $gameId Игра.
     * @param array<int, string> $codes Удалённые коды.
     *
     * @return void
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function clearFolderCodes(int $gameId, array $codes): void
    {
        if ($codes === []) {
            return;
        }

        try {
            $rows = $this->npcRecords->getList(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('game_id', '=', $gameId),
                    new FilterCondition('folder_code', '=', array_values($codes)),
                ]),
                ['id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                ['id'],
            ))->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC folder backfill query is invalid', $exception);
        }

        foreach ($rows as $row) {
            $this->resetFolderCode((int) $row['id']);
        }
    }

    /**
     * Удаляет все папки игры.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws GameInvalidException Если удаление не удалось.
     */
    private function deleteTree(int $gameId): void
    {
        foreach ($this->getListByGame($gameId) as $folder) {
            try {
                $this->folderRecords->delete($folder->getId());
            } catch (RowNotFoundException) {
                continue;
            } catch (RowWriteFailedException $exception) {
                throw new GameInvalidException('NPC folder delete failed', $exception);
            }
        }
    }

    /**
     * Пишет новое дерево папок.
     *
     * @param int $gameId Игра.
     * @param array<int, GameNpcFolderValues> $folders Узлы.
     *
     * @return void
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function addTree(int $gameId, array $folders): void
    {
        if ($folders === []) {
            return;
        }

        $rows = array_map(
            static fn (GameNpcFolderValues $f): array => $f->toRow($gameId),
            $folders,
        );
        try {
            $this->folderRecords->addMany($rows);
        } catch (
            UniqueConstraintException
            | FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC folder row is invalid', $exception);
        }
    }

    /**
     * Возвращает один NPC в корень.
     *
     * @param int $npcId NPC.
     *
     * @return void
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function resetFolderCode(int $npcId): void
    {
        try {
            $this->npcRecords->update($npcId, ['folder_code' => '']);
        } catch (
            RowNotFoundException
            | FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('NPC folder backfill failed', $exception);
        }
    }
}
