<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;

/**
 * Строка outbox-таблицы доставки изменений стола `card_table_delivery`.
 */
final class CardTableDeliveryRecord
{
    /**
     * Создаёт запись строки доставки.
     *
     * @param int $id Курсор.
     * @param int $tableId Стол.
     * @param int $version Версия стола после коммита.
     * @param array<int, array{type: string, id: int}> $keys Нормализованные ключи.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly int $version,
        private readonly array $keys,
    ) {
    }

    /**
     * Собирает запись из строки таблицы.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $id = $fields['id'] ?? null;
        $tableId = $fields['table_id'] ?? null;
        $version = $fields['version'] ?? null;
        $keys = $fields['keys'] ?? null;
        if (!is_int($id) || $id < 1 || !is_int($tableId) || $tableId < 1) {
            throw new CardInvalidException('Card table delivery row is invalid');
        }

        if (!is_int($version) || $version < 1) {
            throw new CardInvalidException('Card table delivery row is invalid');
        }

        if (!is_array($keys)) {
            throw new CardInvalidException('Card table delivery keys are invalid');
        }

        return new self($id, $tableId, $version, (new CardTableDeliveryKeys())->normalize($keys));
    }

    /**
     * Курсор строки.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Стол строки.
     *
     * @return int Id стола.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Версия стола после коммита.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Сырые нормализованные ключи изменений.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    public function getKeys(): array
    {
        return $this->keys;
    }
}
