<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт счётчиков на карту, стул, зону или стол.
 */
interface ICardTableCounters
{
    /**
     * Устанавливает значение счётчика.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип счётчика.
     * @param mixed $count Число.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        mixed $count,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Меняет значение счётчика на дельту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип счётчика.
     * @param mixed $delta Дельта.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function adjustCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        mixed $delta,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Удаляет счётчик цели.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип счётчика.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
