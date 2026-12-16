<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичной страницы определений карт.
 */
final class FindCardDefinitionPageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string|null $q Поиск по названию.
     * @param string|null $form Форма карты.
     * @param int|null $setId Набор.
     * @param string|null $ruleset Система правил.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?string $form = null,
        public readonly ?int $setId = null,
        public readonly ?string $ruleset = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
    }
}
