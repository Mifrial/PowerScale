<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Объявление типа жетона/счётчика в манифесте.
 */
final class ManifestTokenType
{
    /**
     * Создаёт тип жетона.
     *
     * @param string $code Код типа жетона.
     * @param string $title Подпись.
     * @param bool $active Тип жетона включён.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly bool $active = true,
    ) {
    }

    /**
     * Код типа жетона.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись типа жетона.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Тип жетона включён.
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
     * @return array<string, mixed> Поля типа жетона.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'active' => $this->active,
        ];
    }
}
