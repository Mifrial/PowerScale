<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Объединённые поля и слоты вёрстки выбранных типов карты.
 */
final class TypeSchema
{
    /**
     * Создаёт объединённую схему.
     *
     * @param array<int, ManifestField> $fields Поля без дублей.
     * @param array<int, ManifestLayoutSlot> $slots Слоты в порядке появления.
     *
     * @return void
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $slots,
    ) {
    }

    /**
     * Объединённые поля.
     *
     * @return array<int, ManifestField> Поля.
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Объединённые слоты вёрстки.
     *
     * @return array<int, ManifestLayoutSlot> Слоты.
     */
    public function getSlots(): array
    {
        return $this->slots;
    }

    /**
     * Канонический JSON-вид схемы.
     *
     * @return array{fields: array<int, array<string, mixed>>, slots: array<int, array<string, mixed>>} Схема.
     */
    public function toArray(): array
    {
        return [
            'fields' => array_map(static fn (ManifestField $field): array => $field->toArray(), $this->fields),
            'slots' => array_map(static fn (ManifestLayoutSlot $slot): array => $slot->toArray(), $this->slots),
        ];
    }
}
