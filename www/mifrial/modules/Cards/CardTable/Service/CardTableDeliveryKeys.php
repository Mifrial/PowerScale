<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Валидация и нормализация ключей outbox изменений стола.
 */
final class CardTableDeliveryKeys
{
    private const TYPES = ['table', 'seat', 'zone', 'card'];

    /**
     * Нормализует ключи: проверяет тип и id, убирает дубли, сортирует type/id.
     *
     * @param array<int, mixed> $keys Сырые ключи.
     *
     * @return array<int, array{type: string, id: int}> Нормализованные ключи.
     *
     * @throws CardInvalidException Если ключ битый или неизвестного типа.
     */
    public function normalize(array $keys): array
    {
        $seen = [];
        $normalized = [];
        foreach ($keys as $key) {
            $normalizedKey = $this->normalizeKey($key);
            $signature = $normalizedKey['type'] . ':' . $normalizedKey['id'];
            if (isset($seen[$signature])) {
                continue;
            }

            $seen[$signature] = true;
            $normalized[] = $normalizedKey;
        }

        usort(
            $normalized,
            static fn (array $left, array $right): int => [$left['type'], $left['id']]
                <=> [$right['type'], $right['id']],
        );

        return $normalized;
    }

    /**
     * Проверяет и приводит один ключ.
     *
     * @param mixed $key Сырой ключ.
     *
     * @return array{type: string, id: int} Нормализованный ключ.
     *
     * @throws CardInvalidException Если ключ битый или неизвестного типа.
     */
    private function normalizeKey(mixed $key): array
    {
        if (!is_array($key) || !array_key_exists('type', $key) || !array_key_exists('id', $key)) {
            throw new CardInvalidException('Card delivery key is invalid');
        }

        $type = $key['type'];
        $id = $key['id'];
        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            throw new CardInvalidException('Card delivery key is invalid');
        }

        if (!is_int($id) || $id < 1) {
            throw new CardInvalidException('Card delivery key is invalid');
        }

        return ['type' => $type, 'id' => $id];
    }
}
