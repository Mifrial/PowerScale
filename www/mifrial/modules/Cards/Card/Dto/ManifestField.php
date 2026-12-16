<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

use Mifrial\Cards\Card\Enum\CardFieldType;

/**
 * Объявление поля типа карты в манифесте.
 */
final class ManifestField
{
    /**
     * Создаёт поле типа.
     *
     * @param string $code Код поля.
     * @param string $title Подпись.
     * @param CardFieldType $type Тип значения.
     * @param bool $required Обязательность.
     * @param bool $active Поле включено.
     * @param string|null $icon Иконка поля (код MDI) или null.
     * @param string|null $color Цвет иконки в формате #RRGGBB или null.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly CardFieldType $type,
        private readonly bool $required,
        private readonly bool $active = true,
        private readonly ?string $icon = null,
        private readonly ?string $color = null,
    ) {
    }

    /**
     * Код поля.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись поля.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Тип значения.
     *
     * @return CardFieldType Тип.
     */
    public function getType(): CardFieldType
    {
        return $this->type;
    }

    /**
     * Обязательность поля.
     *
     * @return bool Признак.
     */
    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * Поле включено.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Иконка поля.
     *
     * @return string|null Код MDI или null.
     */
    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * Цвет иконки.
     *
     * @return string|null #RRGGBB или null.
     */
    public function getColor(): ?string
    {
        return $this->color;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля поля.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'type' => $this->type->value,
            'required' => $this->required,
            'active' => $this->active,
            'icon' => $this->icon,
            'color' => $this->color,
        ];
    }
}
