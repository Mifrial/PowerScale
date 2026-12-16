<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

use Mifrial\Cards\Card\Enum\StartingSource;

/**
 * Стартовое наполнение зоны по манифесту режима.
 */
final class ManifestStarting
{
    /**
     * Создаёт описание старта зоны.
     *
     * @param StartingSource $source Источник стартовых карт.
     * @param int|null $count Число карт для drawFromDeck.
     * @param int|null $min Минимум ручного выбора.
     * @param int|null $max Максимум ручного выбора.
     * @param bool|null $shuffle Перемешивать личную колоду.
     *
     * @return void
     */
    public function __construct(
        private readonly StartingSource $source,
        private readonly ?int $count = null,
        private readonly ?int $min = null,
        private readonly ?int $max = null,
        private readonly ?bool $shuffle = null,
    ) {
    }

    /**
     * Источник стартовых карт.
     *
     * @return StartingSource Источник.
     */
    public function getSource(): StartingSource
    {
        return $this->source;
    }

    /**
     * Число карт drawFromDeck.
     *
     * @return int|null Число или null.
     */
    public function getCount(): ?int
    {
        return $this->count;
    }

    /**
     * Минимум ручного выбора.
     *
     * @return int|null Минимум или null.
     */
    public function getMin(): ?int
    {
        return $this->min;
    }

    /**
     * Максимум ручного выбора.
     *
     * @return int|null Максимум или null.
     */
    public function getMax(): ?int
    {
        return $this->max;
    }

    /**
     * Признак перемешивания личной колоды.
     *
     * @return bool|null Признак или null.
     */
    public function getShuffle(): ?bool
    {
        return $this->shuffle;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля starting.
     */
    public function toArray(): array
    {
        return match ($this->source) {
            StartingSource::NONE => ['source' => StartingSource::NONE->value],
            StartingSource::SEAT_DECK => [
                'source' => StartingSource::SEAT_DECK->value,
                'shuffle' => $this->shuffle ?? false,
            ],
            StartingSource::DRAW_FROM_DECK => [
                'source' => StartingSource::DRAW_FROM_DECK->value,
                'count' => $this->count ?? 0,
            ],
            StartingSource::MANUAL => [
                'source' => StartingSource::MANUAL->value,
                'min' => $this->min ?? 0,
                'max' => $this->max ?? 0,
            ],
        };
    }
}
