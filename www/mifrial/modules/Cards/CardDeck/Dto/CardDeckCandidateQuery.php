<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto;

use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;

/**
 * Фильтр страницы кандидатов для секции колоды.
 */
final class CardDeckCandidateQuery
{
    /**
     * Собирает фильтр.
     *
     * @param string $ruleset Код системы правил.
     * @param string $mode Код режима.
     * @param string|null $sectionCode Код секции или null без секций.
     * @param string|null $q Поиск по названию.
     * @param string|null $form Форма карты.
     * @param int|null $setId Набор.
     * @param array<int, int> $presentDefinitionIds Карты, уже добавленные в черновик.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     *
     * @throws CardInvalidException Если фильтр или границы страницы недопустимы.
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $mode,
        public readonly ?string $sectionCode = null,
        public readonly ?string $q = null,
        public readonly ?string $form = null,
        public readonly ?int $setId = null,
        public readonly array $presentDefinitionIds = [],
        public readonly int $limit = CardDefinitionLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
        if ($limit < 1 || $limit > CardDefinitionLimits::MAX_PAGE_LIMIT || $offset < 0) {
            throw new CardInvalidException('Card deck candidate page bounds are invalid');
        }

        if ($form !== null && CardForm::tryFrom($form) === null) {
            throw new CardInvalidException('Card deck candidate form filter is invalid', null, ['field' => 'form']);
        }
    }
}
