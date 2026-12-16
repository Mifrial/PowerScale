<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичного списка разделов справочника правил.
 */
final class ListCardGuideSectionsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
    ) {
    }
}
