<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `standee.get`.
 */
final class GetStandeeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Набор.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
    ) {
    }
}
