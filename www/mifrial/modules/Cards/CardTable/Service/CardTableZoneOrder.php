<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;

/**
 * Порядок карт в зоне: позиция ASC, затем id ASC.
 */
final class CardTableZoneOrder
{
    /**
     * Сортирует карты зоны.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     *
     * @return array<int, CardInstanceRecord> Упорядоченные карты.
     */
    public function sort(array $cards): array
    {
        usort($cards, static function (CardInstanceRecord $left, CardInstanceRecord $right): int {
            if ($left->getPosition() !== $right->getPosition()) {
                return $left->getPosition() <=> $right->getPosition();
            }

            return $left->getId() <=> $right->getId();
        });

        return $cards;
    }

    /**
     * Верхняя карта колоды.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     *
     * @return CardInstanceRecord|null Верхняя карта.
     */
    public function top(array $cards): ?CardInstanceRecord
    {
        $sorted = $this->sort($cards);

        return $sorted[0] ?? null;
    }

    /**
     * Верхняя карта стека: максимальная позиция, затем максимальный id.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     *
     * @return CardInstanceRecord|null Верхняя карта.
     */
    public function stackTop(array $cards): ?CardInstanceRecord
    {
        $top = null;
        foreach ($cards as $card) {
            if (
                $top === null
                || $card->getPosition() > $top->getPosition()
                || ($card->getPosition() === $top->getPosition() && $card->getId() > $top->getId())
            ) {
                $top = $card;
            }
        }

        return $top;
    }

    /**
     * План переиндексации позиций 0..N-1.
     *
     * @param array<int, CardInstanceRecord> $cards Карты в желаемом порядке.
     *
     * @return array<int, array{id: int, position: int}> Обновления.
     */
    public function planReindex(array $cards): array
    {
        $updates = [];
        foreach (array_values($cards) as $position => $card) {
            $updates[] = ['id' => $card->getId(), 'position' => $position];
        }

        return $updates;
    }

    /**
     * Вставляет карту в список по позиции.
     *
     * @param array<int, CardInstanceRecord> $cards Упорядоченные карты.
     * @param CardInstanceRecord $card Карта.
     * @param int $position Позиция вставки.
     *
     * @return array<int, CardInstanceRecord> Новый порядок.
     */
    public function insert(array $cards, CardInstanceRecord $card, int $position): array
    {
        $without = array_values(array_filter(
            $cards,
            static fn (CardInstanceRecord $item): bool => $item->getId() !== $card->getId(),
        ));
        if ($position < 0 || $position > count($without)) {
            throw new CardTableDeniedException('Card position is invalid');
        }

        array_splice($without, $position, 0, [$card]);

        return $without;
    }

    /**
     * Карты зоны, кроме указанной.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     * @param int $excludeId Id исключаемой карты.
     *
     * @return array<int, CardInstanceRecord> Остаток.
     */
    public function withoutCard(array $cards, int $excludeId): array
    {
        return array_values(array_filter(
            $cards,
            static fn (CardInstanceRecord $card): bool => $card->getId() !== $excludeId,
        ));
    }
}
