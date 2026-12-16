<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход полной правки раздела справочника правил.
 */
final class UpdateCardGuideSectionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор раздела.
     * @param string $title Заголовок.
     * @param string $html HTML-текст.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $html,
    ) {
    }
}
