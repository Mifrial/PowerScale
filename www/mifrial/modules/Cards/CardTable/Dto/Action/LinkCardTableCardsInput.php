<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход действия cardTable.
 */
final class LinkCardTableCardsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $parentInstanceId Родитель.
     * @param int $childInstanceId Потомок.
     * @param string $kind Вид связи.
     * @param OptionalInt $position Позиция (необязательна).
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $parentInstanceId,
        public readonly int $childInstanceId,
        public readonly string $kind,
        public readonly OptionalInt $position,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
