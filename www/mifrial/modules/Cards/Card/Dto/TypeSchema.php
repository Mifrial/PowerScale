<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Объединённые поля и блоки вёрстки выбранных типов карты.
 */
final class TypeSchema
{
    /**
     * Создаёт объединённую схему.
     *
     * @param array<int, ManifestField> $fields Поля без дублей.
     * @param array<int, ManifestLayoutBlock> $blocks Блоки в порядке появления.
     *
     * @return void
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $blocks,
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
     * Объединённые блоки вёрстки.
     *
     * @return array<int, ManifestLayoutBlock> Блоки.
     */
    public function getBlocks(): array
    {
        return $this->blocks;
    }

    /**
     * Канонический JSON-вид схемы.
     *
     * @return array{fields: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>} Схема.
     */
    public function toArray(): array
    {
        return [
            'fields' => array_map(static fn (ManifestField $field): array => $field->toArray(), $this->fields),
            'blocks' => array_map(static fn (ManifestLayoutBlock $block): array => $block->toArray(), $this->blocks),
        ];
    }
}
