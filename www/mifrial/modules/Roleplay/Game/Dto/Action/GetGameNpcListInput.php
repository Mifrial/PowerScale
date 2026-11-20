<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.getNpcList: фильтр, курсор и размер страницы.
 */
final class GetGameNpcListInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param string $query Подстрока по имени и тегам.
     * @param array<mixed> $tags Точные теги (AND).
     * @param string $cursor Id последней просмотренной сырой строки.
     * @param int $limit Размер страницы 1..200.
     * @param bool $withFacets Запросить подсказки тегов.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly string $query = '',
        public readonly array $tags = [],
        public readonly string $cursor = '',
        public readonly int $limit = 50,
        public readonly bool $withFacets = false,
    ) {
    }
}
