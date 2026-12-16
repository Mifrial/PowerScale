<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичного чтения манифеста по коду.
 */
final class GetRulesetByCodeInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $code Код системы правил.
     *
     * @return void
     */
    public function __construct(
        public readonly string $code,
    ) {
    }
}
