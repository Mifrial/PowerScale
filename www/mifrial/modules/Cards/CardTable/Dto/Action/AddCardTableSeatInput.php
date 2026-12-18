<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class AddCardTableSeatInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $position Позиция.
     * @param int $expectedVersion Ожидаемая версия.
     * @param ?int $reservedUserId Резерв.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $position,
        public readonly int $expectedVersion,
        public readonly ?int $reservedUserId = null,
        public readonly ?int $seatId = null,
    ) {
    }
}
