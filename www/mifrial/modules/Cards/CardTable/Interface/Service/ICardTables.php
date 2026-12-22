<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableNew;
use Mifrial\Cards\CardTable\Dto\CardTablePage;
use Mifrial\Cards\CardTable\Dto\CardTableQuery;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный порт жизненного цикла карточных столов.
 */
interface ICardTables
{
    /**
     * Страница доступных актору столов.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableQuery $query Фильтр.
     *
     * @return CardTablePage Страница.
     */
    public function findPage(RequestActor $actor, CardTableQuery $query): CardTablePage;

    /**
     * Снимок стола под актора.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableSnapshot Снимок.
     */
    public function getSnapshot(RequestActor $actor, int $tableId, ?int $seatId = null): CardTableSnapshot;

    /**
     * Создаёт стол.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableNew $new Поля.
     *
     * @return int Id стола.
     */
    public function createTable(RequestActor $actor, CardTableNew $new): int;

    /**
     * Меняет название стола.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param string $name Название.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function updateTable(
        RequestActor $actor,
        int $tableId,
        string $name,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Удаляет стол в подготовке.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function deleteTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta;

    /**
     * Занимает стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function joinTable(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Освобождает свой стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function leaveTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta;

    /**
     * Запускает стол.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param bool $randomTurnOrder Случайный порядок хода.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function startTable(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        bool $randomTurnOrder = false,
    ): CardTableCommandMeta;

    /**
     * Завершает идущий стол.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function finishTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta;
}
