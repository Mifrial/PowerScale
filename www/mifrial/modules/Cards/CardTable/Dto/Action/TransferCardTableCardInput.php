<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class TransferCardTableCardInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Целевая зона.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $cardId,
        public readonly int $targetZoneId,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
