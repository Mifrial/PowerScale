<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход действия cardTable.
 */
final class AdjustCardTableCounterInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param string $targetType Вид цели.
     * @param OptionalInt $targetId Id цели (необязателен для table).
     * @param string $type Тип счётчика.
     * @param mixed $delta Дельта.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $targetType,
        public readonly OptionalInt $targetId,
        public readonly string $type,
        public readonly mixed $delta,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
