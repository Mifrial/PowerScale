<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class StartCardTableInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     * @param bool $randomTurnOrder Случайный порядок хода.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
        public readonly bool $randomTurnOrder = false,
    ) {
    }
}
