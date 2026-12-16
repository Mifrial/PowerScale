<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход правки системы правил.
 */
final class UpdateCardRulesetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор.
     * @param mixed $manifest JSON-объект манифеста.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly mixed $manifest,
    ) {
    }
}
