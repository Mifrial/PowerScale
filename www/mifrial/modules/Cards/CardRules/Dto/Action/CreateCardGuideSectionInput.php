<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход создания раздела справочника правил.
 */
final class CreateCardGuideSectionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Код системы правил.
     * @param string $title Заголовок.
     * @param string $html HTML-текст.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $title,
        public readonly string $html,
    ) {
    }
}
