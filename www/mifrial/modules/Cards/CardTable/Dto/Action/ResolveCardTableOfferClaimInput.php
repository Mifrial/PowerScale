<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.resolveOfferClaim.
 */
final class ResolveCardTableOfferClaimInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Стол.
     * @param int $offerId Показ.
     * @param bool $accept Подтвердить заявку.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly int $offerId,
        public readonly bool $accept,
        public readonly int $expectedVersion,
        public readonly ?int $seatId = null,
    ) {
    }
}
