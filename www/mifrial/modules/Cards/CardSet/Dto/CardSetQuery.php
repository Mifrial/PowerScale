<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;

/**
 * Фильтр публичной страницы наборов карт.
 */
final class CardSetQuery
{
    /**
     * Собирает фильтр.
     *
     * @param string|null $q Поиск по названию.
     * @param string|null $ruleset Система правил.
     * @param int|null $ownerId Владелец.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     *
     * @throws CardInvalidException Если границы страницы недопустимы.
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?string $ruleset = null,
        public readonly ?int $ownerId = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
        if ($limit < 1 || $limit > CardDefinitionLimits::MAX_PAGE_LIMIT || $offset < 0) {
            throw new CardInvalidException('Card set page bounds are invalid');
        }
    }
}
