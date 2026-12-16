<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Объявление типа карты: поля и раскладка блоков.
 */
final class ManifestType
{
    /**
     * Создаёт тип карты.
     *
     * @param string $code Код типа.
     * @param string $title Подпись.
     * @param bool $active Тип включён.
     * @param array<int, ManifestField> $fields Поля типа.
     * @param array<int, ManifestLayoutBlock> $layout Раскладка типа.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly bool $active,
        private readonly array $fields,
        private readonly array $layout,
    ) {
    }

    /**
     * Код типа.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись типа.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Тип активен.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Поля типа.
     *
     * @return array<int, ManifestField> Поля.
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Раскладка типа.
     *
     * @return array<int, ManifestLayoutBlock> Блоки.
     */
    public function getLayout(): array
    {
        return $this->layout;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля типа.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'active' => $this->active,
            'fields' => array_map(static fn (ManifestField $field): array => $field->toArray(), $this->fields),
            'layout' => array_map(static fn (ManifestLayoutBlock $block): array => $block->toArray(), $this->layout),
        ];
    }
}
