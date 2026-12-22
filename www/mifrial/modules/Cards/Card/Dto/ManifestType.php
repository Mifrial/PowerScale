<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Объявление типа карты: поля и раскладка слотов.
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
     * @param array<int, ManifestLayoutSlot> $layout Раскладка типа.
     * @param string|null $icon Иконка типа.
     * @param bool $groupExpanded Группа связей этого типа развёрнута по умолчанию.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly bool $active,
        private readonly array $fields,
        private readonly array $layout,
        private readonly ?string $icon = null,
        private readonly bool $groupExpanded = false,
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
     * Иконка типа.
     *
     * @return string|null Иконка.
     */
    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * Группа связей типа развёрнута по умолчанию.
     *
     * @return bool Признак.
     */
    public function isGroupExpanded(): bool
    {
        return $this->groupExpanded;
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
     * @return array<int, ManifestLayoutSlot> Слоты.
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
            'icon' => $this->icon,
            'groupExpanded' => $this->groupExpanded,
            'fields' => array_map(static fn (ManifestField $field): array => $field->toArray(), $this->fields),
            'layout' => array_map(static fn (ManifestLayoutSlot $slot): array => $slot->toArray(), $this->layout),
        ];
    }
}
