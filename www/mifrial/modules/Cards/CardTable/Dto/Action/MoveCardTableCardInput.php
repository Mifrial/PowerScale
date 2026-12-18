<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class MoveCardTableCardInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Целевая зона.
     * @param int $targetPosition Позиция.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     * @param bool|null $faceUp Лицом вверх после переноса (null — рука→поле лицом вверх, иначе по правилам зоны).
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $cardId,
        public readonly int $targetZoneId,
        public readonly int $targetPosition,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
        public readonly ?bool $faceUp = null,
    ) {
    }
}
