<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;

/**
 * Фильтр страницы карточных столов.
 */
final class CardTableQuery
{
    /**
     * Собирает фильтр.
     *
     * @param bool $includeFinished Показать завершённые.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return void
     *
     * @throws CardInvalidException Если границы недопустимы.
     */
    public function __construct(
        public readonly bool $includeFinished = false,
        public readonly int $limit = CardTableLimits::DEFAULT_PAGE_LIMIT,
        public readonly int $offset = 0,
    ) {
        if ($limit < 1 || $limit > CardTableLimits::MAX_PAGE_LIMIT || $offset < 0) {
            throw new CardInvalidException('Card table page bounds are invalid');
        }
    }
}
