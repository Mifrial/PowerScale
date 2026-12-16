<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход перестановки разделов справочника правил.
 */
final class ReorderCardGuideSectionsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int|string, mixed> $ids Полная перестановка id разделов.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly array $ids,
    ) {
    }
}
