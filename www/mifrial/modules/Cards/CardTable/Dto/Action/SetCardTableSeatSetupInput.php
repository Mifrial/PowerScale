<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class SetCardTableSeatSetupInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $seatId Стул.
     * @param mixed $zones Сырой список выборов зон.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $seatId,
        public readonly mixed $zones,
        public readonly int $expectedVersion,
    ) {
    }
}
