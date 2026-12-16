<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход мягкого включения/выключения системы правил.
 */
final class SetCardRulesetActiveInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг активности.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly bool $active,
    ) {
    }
}
