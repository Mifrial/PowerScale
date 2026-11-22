<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.findPackCreatures` — пикер по подключённым вариациям.
 */
final class FindBestiaryPackCreaturesInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $scope Область.
     * @param array<mixed> $variationIds Вариации.
     * @param OptionalString $query Поиск.
     * @param OptionalArray $tags Теги.
     * @param OptionalInt $cursor Курсор.
     * @param OptionalInt $limit Предел.
     *
     * @return void
     */
    public function __construct(
        public readonly string $scope,
        public readonly array $variationIds,
        public readonly OptionalString $query,
        public readonly OptionalArray $tags,
        public readonly OptionalInt $cursor,
        public readonly OptionalInt $limit,
    ) {
    }
}
