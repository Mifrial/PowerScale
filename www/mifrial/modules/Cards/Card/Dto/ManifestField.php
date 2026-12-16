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
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly CardFieldType $type,
        private readonly bool $required,
        private readonly bool $active = true,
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
        ];
    }
}
