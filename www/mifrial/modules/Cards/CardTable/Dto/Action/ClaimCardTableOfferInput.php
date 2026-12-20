<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.claimOffer.
 */
final class ClaimCardTableOfferInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $offerId Показ.
     * @param string $kind Вид заявки take|play.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $offerId,
        public readonly string $kind,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
