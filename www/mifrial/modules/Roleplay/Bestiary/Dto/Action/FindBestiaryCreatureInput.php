<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.findPage`.
 */
final class FindBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param OptionalString $scope Фильтр области.
     * @param OptionalArray $tags Теги (поле B5).
     * @param OptionalString $query Подстрока имени.
     * @param OptionalInt $cursor Сдвиг.
     * @param OptionalInt $limit Размер страницы.
     * @param OptionalInt $gameId Игра для области game.
     *
     * @return void
     */
    public function __construct(
        public readonly OptionalString $scope,
        public readonly OptionalArray $tags,
        public readonly OptionalString $query,
        public readonly OptionalInt $cursor,
        public readonly OptionalInt $limit,
        public readonly OptionalInt $gameId,
    ) {
    }
}
