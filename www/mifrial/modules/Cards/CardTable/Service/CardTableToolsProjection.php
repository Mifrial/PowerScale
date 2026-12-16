<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\CardCounterRecord;
use Mifrial\Cards\CardTable\Dto\CardLinkRecord;
use Mifrial\Cards\CardTable\Dto\CardOverrideRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;

/**
 * Собирает счётчики, оверрайды и видимые связи для JSON-проекции стола.
 */
final class CardTableToolsProjection
{
    /**
     * Счётчики по ключу type:id, отсортированные по type ASC.
     *
     * @param array<int, CardCounterRecord> $records Счётчики.
     *
     * @return array<string, array<int, array{type: string, count: int}>> Счётчики по целям.
     */
    public function groupCounters(array $records): array
    {
        $grouped = [];
        foreach ($records as $record) {
            $key = $record->getTargetType()->value . ':' . $record->getTargetId();
            $grouped[$key][] = ['type' => $record->getType(), 'count' => $record->getCount()];
        }

        foreach ($grouped as &$list) {
            usort($list, static fn (array $left, array $right): int => strcmp($left['type'], $right['type']));
        }

        unset($list);

        return $grouped;
    }

    /**
     * Счётчики конкретной цели.
     *
     * @param array<string, array<int, array{type: string, count: int}>> $grouped Сгруппированные.
     * @param CounterTargetType $targetType Вид цели.
     * @param int $targetId Id цели.
     *
     * @return array<int, array{type: string, count: int}> Счётчики.
     */
    public function countersFor(array $grouped, CounterTargetType $targetType, int $targetId): array
    {
        return $grouped[$targetType->value . ':' . $targetId] ?? [];
    }

    /**
     * Оверрайды видимых экземпляров по instanceId, отсортированные по field ASC.
     *
     * @param array<int, CardOverrideRecord> $records Оверрайды.
     * @param array<int, true> $visibleCardIds Видимые экземпляры.
     *
     * @return array<int, array<int, array{field: string, value: mixed, until: string}>> Оверрайды по id.
     */
    public function groupOverrides(array $records, array $visibleCardIds): array
    {
        $grouped = [];
        foreach ($records as $record) {
            if (!isset($visibleCardIds[$record->getInstanceId()])) {
                continue;
            }

            $grouped[$record->getInstanceId()][] = [
                'field' => $record->getField(),
                'value' => $record->getValue(),
                'until' => $record->getUntil(),
            ];
        }

        foreach ($grouped as &$list) {
            usort($list, static fn (array $left, array $right): int => strcmp($left['field'], $right['field']));
        }

        unset($list);

        return $grouped;
    }

    /**
     * Видимые связи в порядке parentInstanceId, kind, position, id.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param array<int, true> $visibleCardIds Видимые лица карт.
     *
     * @return array<int, array<string, mixed>> Связи.
     */
    public function visibleLinks(CardTableSnapshot $snapshot, array $visibleCardIds): array
    {
        $links = array_values(array_filter(
            $snapshot->getLinkRecords(),
            static fn (CardLinkRecord $link): bool => isset($visibleCardIds[$link->getParentInstanceId()])
                && isset($visibleCardIds[$link->getChildInstanceId()]),
        ));
        usort($links, static fn (CardLinkRecord $left, CardLinkRecord $right): int => [
            $left->getParentInstanceId(),
            $left->getKind()->value,
            $left->getPosition(),
            $left->getId(),
        ] <=> [
            $right->getParentInstanceId(),
            $right->getKind()->value,
            $right->getPosition(),
            $right->getId(),
        ]);

        return array_map(static fn (CardLinkRecord $link): array => [
            'id' => $link->getId(),
            'parentInstanceId' => $link->getParentInstanceId(),
            'childInstanceId' => $link->getChildInstanceId(),
            'kind' => $link->getKind()->value,
            'position' => $link->getPosition(),
        ], $links);
    }
}
