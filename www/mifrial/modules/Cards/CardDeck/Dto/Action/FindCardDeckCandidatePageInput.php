<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход страницы кандидатов для секции колоды.
 */
final class FindCardDeckCandidatePageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Код системы правил.
     * @param string $mode Код режима.
     * @param string|null $sectionCode Код секции или null без секций.
     * @param string|null $q Поиск по названию.
     * @param string|null $form Форма карты.
     * @param int|null $setId Набор.
     * @param mixed $presentDefinitionIds Карты, уже добавленные в черновик.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $mode,
        public readonly ?string $sectionCode = null,
        public readonly ?string $q = null,
        public readonly ?string $form = null,
        public readonly ?int $setId = null,
        public readonly mixed $presentDefinitionIds = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
    }
}
