<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;

/**
 * Фильтр публичной страницы определений карт.
 */
final class CardDefinitionQuery
{
    /**
     * Собирает фильтр.
     *
     * @param string|null $q Поиск по названию.
     * @param string|null $form Форма карты.
     * @param int|null $setId Набор.
     * @param string|null $ruleset Система правил.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     *
     * @throws CardInvalidException Если границы или форма недопустимы.
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?string $form = null,
        public readonly ?int $setId = null,
        public readonly ?string $ruleset = null,
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
        if ($limit < 1 || $limit > CardDefinitionLimits::MAX_PAGE_LIMIT || $offset < 0) {
            throw new CardInvalidException('Card definition page bounds are invalid');
        }

        if ($form !== null && CardForm::tryFrom($form) === null) {
            throw new CardInvalidException('Card definition form filter is invalid');
        }
    }
}
