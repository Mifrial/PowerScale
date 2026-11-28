<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Closure;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;

/**
 * Единая карта ошибок SmartTable в ошибки игровой сцены.
 */
final class GameSceneRowErrors
{
    /**
     * Вставляет строку.
     *
     * @param Closure $write Операция вставки.
     * @param string $message Текст ошибки значений.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function add(Closure $write, string $message): int
    {
        try {
            return $write();
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException
            | ReferenceConstraintException
            | UniqueConstraintException $exception
        ) {
            throw new GameInvalidException($message, $exception);
        }
    }

    /**
     * Вставляет строку по карте полей.
     *
     * @param IOpenedRecords $records Строки.
     * @param array<string, mixed> $fields Поля.
     * @param string $message Текст ошибки значений.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function insert(IOpenedRecords $records, array $fields, string $message): int
    {
        return $this->add(fn (): int => $records->add($fields), $message);
    }

    /**
     * Пишет строку по id.
     *
     * @param IOpenedRecords $records Строки.
     * @param int $rowId Id.
     * @param array<string, mixed> $fields Поля.
     * @param string $message Текст ошибки значений.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function updateById(IOpenedRecords $records, int $rowId, array $fields, string $message): void
    {
        try {
            $records->update($rowId, $fields);
        } catch (RowNotFoundException $exception) {
            throw new GameNotFoundException('Game scene row was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException
            | UniqueConstraintException $exception
        ) {
            throw new GameInvalidException($message, $exception);
        }
    }

    /**
     * Удаляет строку по id.
     *
     * @param IOpenedRecords $records Строки.
     * @param int $rowId Id.
     * @param string $message Текст ошибки ссылок.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function deleteById(IOpenedRecords $records, int $rowId, string $message): void
    {
        try {
            $records->delete($rowId);
        } catch (RowNotFoundException $exception) {
            throw new GameNotFoundException('Game scene row was not found', $exception);
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new GameInvalidException($message, $exception);
        }
    }

    /**
     * Читает страницу строк.
     *
     * @param IOpenedRecords $records Строки.
     * @param ListQuery $query Запрос.
     * @param string $message Текст ошибки выборки.
     *
     * @return ListResult Страница.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function list(IOpenedRecords $records, ListQuery $query, string $message): ListResult
    {
        try {
            return $records->getList($query);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new GameInvalidException($message, $exception);
        }
    }
}
