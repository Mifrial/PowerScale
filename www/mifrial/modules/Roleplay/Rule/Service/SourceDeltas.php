<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Service;

/**
 * Схлопывание вкладов по источнику.
 *
 * От одного источника остаются сильнейший бонус и сильнейший штраф; разные
 * источники суммируются. Вклад без источника считается отдельным источником
 * и не схлопывается с другим таким же.
 */
final class SourceDeltas
{
    /**
     * Схлопывает вклады.
     *
     * @param list<array{source: string|null, delta: int}> $entries Вклады.
     *
     * @return list<array{source: string|null, delta: int}> Вклады после схлопывания.
     */
    public static function collapse(array $entries): array
    {
        $groups = [];
        foreach ($entries as $index => $entry) {
            if ($entry['delta'] === 0) {
                continue;
            }

            $key = $entry['source'] ?? "\0" . $index;
            $groups[$key][] = $entry['delta'];
        }

        $result = [];
        foreach ($groups as $key => $deltas) {
            $positive = 0;
            $negative = 0;
            foreach ($deltas as $delta) {
                if ($delta > $positive) {
                    $positive = $delta;
                }

                if ($delta < $negative) {
                    $negative = $delta;
                }
            }

            $delta = $positive + $negative;
            if ($delta === 0) {
                continue;
            }

            $result[] = [
                'source' => str_starts_with((string) $key, "\0") ? null : (string) $key,
                'delta' => $delta,
            ];
        }

        return $result;
    }

    /**
     * Нетто вкладов.
     *
     * @param list<array{source: string|null, delta: int}> $entries Вклады.
     *
     * @return int Сумма после схлопывания.
     */
    public static function net(array $entries): int
    {
        $net = 0;
        foreach (self::collapse($entries) as $entry) {
            $net += $entry['delta'];
        }

        return $net;
    }
}
