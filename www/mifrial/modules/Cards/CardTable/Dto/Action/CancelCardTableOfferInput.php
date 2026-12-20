<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.cancelOffer.
 */
final class CancelCardTableOfferInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $offerId Показ.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $offerId,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
