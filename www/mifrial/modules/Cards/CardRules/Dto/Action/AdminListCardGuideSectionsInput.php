<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход админского списка разделов справочника правил.
 */
final class AdminListCardGuideSectionsInput implements IActionInput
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
