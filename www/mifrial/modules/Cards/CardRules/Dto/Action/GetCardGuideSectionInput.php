<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход админского чтения раздела справочника правил.
 */
final class GetCardGuideSectionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор раздела.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
    ) {
    }
}
