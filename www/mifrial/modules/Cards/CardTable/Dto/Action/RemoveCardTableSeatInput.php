<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class RemoveCardTableSeatInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $seatId Стул.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $activeSeatId Активный стул для проекции ответа.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $seatId,
        public readonly int $expectedVersion,
        public readonly ?int $activeSeatId = null,
    ) {
    }
}
