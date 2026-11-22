<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.findVariationCandidates` — кандидаты для вхождения в вариацию.
 */
final class FindBestiaryVariationCandidatesInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $variationId Вариация пака.
     * @param OptionalString $query Поиск по имени.
     * @param OptionalArray $tags Теги.
     * @param OptionalInt $limit Предел.
     *
     * @return void
     */
    public function __construct(
        public readonly int $variationId,
        public readonly OptionalString $query,
        public readonly OptionalArray $tags,
        public readonly OptionalInt $limit,
    ) {
    }
}
