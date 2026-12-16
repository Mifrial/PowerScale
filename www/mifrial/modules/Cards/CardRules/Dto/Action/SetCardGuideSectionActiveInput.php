<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход мягкого включения/выключения раздела справочника правил.
 */
final class SetCardGuideSectionActiveInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор раздела.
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
