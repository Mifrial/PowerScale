<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

/**
 * Серверное перемешивание карт.
 */
final class CardTableShuffler
{
    /**
     * Перемешивает список, сохраняя мультимножество.
     *
     * @param array<int, mixed> $items Элементы.
     *
     * @return array<int, mixed> Перестановка.
     */
    public function shuffle(array $items): array
    {
        $result = array_values($items);
        shuffle($result);

        return $result;
    }
}
