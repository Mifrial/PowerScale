<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class SetCardTableTurnInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $targetSeatId Целевой стул.
     * @param int|null $seatId Активный стул.
     * @param bool $advance Передать ход следующему по порядку.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $expectedVersion,
        public readonly ?int $targetSeatId = null,
        public readonly ?int $seatId = null,
        public readonly bool $advance = false,
    ) {
    }
}
