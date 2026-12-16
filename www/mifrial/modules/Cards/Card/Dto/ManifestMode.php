<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Режим системы правил: набор зон и их наполнения.
 */
final class ManifestMode
{
    /**
     * Создаёт режим манифеста.
     *
     * @param string $code Код режима.
     * @param string $title Подпись.
     * @param bool $active Режим включён.
     * @param array<int, ManifestZone> $zones Зоны режима.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly bool $active,
        private readonly array $zones,
    ) {
    }

    /**
     * Код режима.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись режима.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Режим активен.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Зоны режима.
     *
     * @return array<int, ManifestZone> Зоны.
     */
    public function getZones(): array
    {
        return $this->zones;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля режима.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'active' => $this->active,
            'zones' => array_map(static fn (ManifestZone $zone): array => $zone->toArray(), $this->zones),
        ];
    }
}
