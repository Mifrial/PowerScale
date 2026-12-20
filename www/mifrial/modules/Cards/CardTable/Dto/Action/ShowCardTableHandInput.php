<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.showHand.
 */
final class ShowCardTableHandInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param array<int, int> $cardIds Карты своей руки.
     * @param int|null $targetSeatId Целевой стул (null — всем).
     * @param bool $faceUp Лицом вверх.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly array $cardIds,
        public readonly ?int $targetSeatId,
        public readonly bool $faceUp,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
