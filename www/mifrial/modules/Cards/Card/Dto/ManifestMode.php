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
     * @param ManifestDeck|null $deck Состав колоды режима.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly bool $active,
        private readonly array $zones,
        private readonly ?ManifestDeck $deck = null,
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
     * Состав колоды режима.
     *
     * @return ManifestDeck|null Описание или null.
     */
    public function getDeck(): ?ManifestDeck
    {
        return $this->deck;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля режима.
     */
    public function toArray(): array
    {
        $data = [
            'code' => $this->code,
            'title' => $this->title,
            'active' => $this->active,
            'zones' => array_map(static fn (ManifestZone $zone): array => $zone->toArray(), $this->zones),
        ];
        if ($this->deck instanceof ManifestDeck) {
            $data['deck'] = $this->deck->toArray();
        }

        return $data;
    }
}
