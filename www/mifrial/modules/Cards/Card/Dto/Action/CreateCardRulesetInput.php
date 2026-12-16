<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход создания системы правил.
 */
final class CreateCardRulesetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param mixed $manifest JSON-объект манифеста.
     *
     * @return void
     */
    public function __construct(
        public readonly mixed $manifest,
    ) {
    }
}
