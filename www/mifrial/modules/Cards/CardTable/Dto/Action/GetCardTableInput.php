<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class GetCardTableInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор стола.
     * @param int|null $seatId Активный стул.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly ?int $seatId = null,
    ) {
    }
}
