<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class RotateCardTableCardInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $cardId Карта.
     * @param bool $rotated Поворот.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $cardId,
        public readonly bool $rotated,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
