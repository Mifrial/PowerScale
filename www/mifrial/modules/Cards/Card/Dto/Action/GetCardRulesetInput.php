<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход админского чтения системы правил по id.
 */
final class GetCardRulesetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
    ) {
    }
}
