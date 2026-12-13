<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `standee.disable`.
 */
final class DisableStandeeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Набор.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
    ) {
    }
}
