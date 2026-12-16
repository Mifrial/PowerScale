<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичной страницы колод.
 */
final class FindCardDeckPageInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string|null $q Поиск по названию.
     * @param string|null $ruleset Система правил.
     * @param string|null $mode Режим.
     * @param int|null $ownerId Владелец.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?string $ruleset = null,
        public readonly ?string $mode = null,
        public readonly ?int $ownerId = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
    }
}
