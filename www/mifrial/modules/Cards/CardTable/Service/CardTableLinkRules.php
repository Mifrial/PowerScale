<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardLinkRecord;
use Mifrial\Cards\CardTable\Enum\CardLinkKind;

/**
 * Stateless-правила связей карт: вид, циклы, дубли и порядок.
 */
final class CardTableLinkRules
{
    /**
     * Нормализует вид связи.
     *
     * @param string $raw Сырой вид.
     *
     * @return CardLinkKind Вид.
     */
    public function normalizeKind(string $raw): CardLinkKind
    {
        $kind = trim($raw);
        $parsed = $kind !== '' && mb_strlen($kind, 'UTF-8') <= CardTableLimits::LINK_KIND_MAX
            ? CardLinkKind::tryFrom($kind)
            : null;
        if (!$parsed instanceof CardLinkKind) {
            throw new CardInvalidException('Card link kind is invalid', null, ['field' => 'kind']);
        }

        return $parsed;
    }

    /**
     * Запрещает связь карты с собой.
     *
     * @param int $parentId Родитель.
     * @param int $childId Потомок.
     *
     * @return void
     */
    public function assertNotSelf(int $parentId, int $childId): void
    {
        if ($parentId === $childId) {
            throw new CardInvalidException('Card cannot link to itself', null, ['field' => 'childInstanceId']);
        }
    }

    /**
     * Запрещает дубль связи той же пары и вида.
     *
     * @param array<int, CardLinkRecord> $links Связи стола.
     * @param int $parentId Родитель.
     * @param int $childId Потомок.
     * @param CardLinkKind $kind Вид.
     *
     * @return void
     */
    public function assertUnique(array $links, int $parentId, int $childId, CardLinkKind $kind): void
    {
        foreach ($links as $link) {
            if (
                $link->getParentInstanceId() === $parentId
                && $link->getChildInstanceId() === $childId
                && $link->getKind() === $kind
            ) {
                throw new CardInvalidException('Card link already exists', null, ['field' => 'childInstanceId']);
            }
        }
    }

    /**
     * Запрещает цикл в ориентированном графе связей стола.
     *
     * @param array<int, CardLinkRecord> $links Связи стола.
     * @param int $parentId Родитель нового ребра.
     * @param int $childId Потомок нового ребра.
     *
     * @return void
     */
    public function assertNoCycle(array $links, int $parentId, int $childId): void
    {
        $this->assertNotSelf($parentId, $childId);
        $adjacency = [];
        foreach ($links as $link) {
            $adjacency[$link->getParentInstanceId()][] = $link->getChildInstanceId();
        }

        $stack = [$childId];
        $visited = [];
        while ($stack !== []) {
            $node = array_pop($stack);
            if (isset($visited[$node])) {
                continue;
            }

            if ($node === $parentId) {
                throw new CardInvalidException('Card link creates a cycle', null, ['field' => 'childInstanceId']);
            }

            $visited[$node] = true;
            foreach ($adjacency[$node] ?? [] as $next) {
                $stack[] = $next;
            }
        }
    }

    /**
     * Нормализует позицию новой связи и считает append-позицию.
     *
     * @param array<int, CardLinkRecord> $links Связи стола.
     * @param int $parentId Родитель.
     * @param CardLinkKind $kind Вид.
     * @param int|null $position Явная позиция или null.
     *
     * @return int Позиция.
     */
    public function normalizePosition(array $links, int $parentId, CardLinkKind $kind, ?int $position): int
    {
        if ($position !== null) {
            if ($position < 0 || $position > CardTableLimits::MAX_POSITION) {
                throw new CardInvalidException('Card link position is invalid', null, ['field' => 'position']);
            }

            return $position;
        }

        $max = null;
        foreach ($links as $link) {
            if ($link->getParentInstanceId() !== $parentId || $link->getKind() !== $kind) {
                continue;
            }

            if ($max === null || $link->getPosition() > $max) {
                $max = $link->getPosition();
            }
        }

        $next = $max === null ? 0 : $max + 1;
        if ($next > CardTableLimits::MAX_POSITION) {
            throw new CardInvalidException('Card link position overflow', null, ['field' => 'position']);
        }

        return $next;
    }

    /**
     * Видна ли связь при заданном множестве видимых лиц карт.
     *
     * @param CardLinkRecord $link Связь.
     * @param array<int, true> $visibleCardIds Видимые лица.
     *
     * @return bool Признак.
     */
    public function isVisibleLink(CardLinkRecord $link, array $visibleCardIds): bool
    {
        return isset($visibleCardIds[$link->getParentInstanceId()])
            && isset($visibleCardIds[$link->getChildInstanceId()]);
    }
}
