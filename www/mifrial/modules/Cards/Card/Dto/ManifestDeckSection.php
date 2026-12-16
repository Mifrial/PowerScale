<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Секция состава колоды в режиме манифеста.
 */
final class ManifestDeckSection
{
    /**
     * Создаёт секцию колоды.
     *
     * @param string $code Код секции.
     * @param string $title Подпись.
     * @param int $min Минимум карт.
     * @param int $max Максимум карт.
     * @param array<int, string> $cardTypes Допустимые типы карт (пусто — любые).
     * @param array<int, string> $excludeCardTypes Исключённые типы карт.
     * @param array<int, array{field: string, value: string|int|float|bool}> $fieldFilters Фильтры по значениям полей.
     * @param int $maxCopies Максимум копий одной карты в секции.
     * @param string $targetZone Код зоны материализации.
     * @param bool $shuffle Перемешивать при материализации.
     * @param bool|null $faceUp Лицом вверх при материализации (null — по виду зоны).
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly int $min,
        private readonly int $max,
        private readonly array $cardTypes,
        private readonly array $excludeCardTypes,
        private readonly array $fieldFilters,
        private readonly int $maxCopies,
        private readonly string $targetZone,
        private readonly bool $shuffle,
        private readonly ?bool $faceUp,
    ) {
    }

    /**
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return int Минимум.
     */
    public function getMin(): int
    {
        return $this->min;
    }

    /**
     * @return int Максимум.
     */
    public function getMax(): int
    {
        return $this->max;
    }

    /**
     * @return array<int, string> Допустимые типы.
     */
    public function getCardTypes(): array
    {
        return $this->cardTypes;
    }

    /**
     * @return array<int, string> Исключённые типы.
     */
    public function getExcludeCardTypes(): array
    {
        return $this->excludeCardTypes;
    }

    /**
     * @return array<int, array{field: string, value: string|int|float|bool}> Фильтры полей.
     */
    public function getFieldFilters(): array
    {
        return $this->fieldFilters;
    }

    /**
     * @return int Лимит копий.
     */
    public function getMaxCopies(): int
    {
        return $this->maxCopies;
    }

    /**
     * @return string Целевая зона.
     */
    public function getTargetZone(): string
    {
        return $this->targetZone;
    }

    /**
     * @return bool Перемешивание.
     */
    public function isShuffle(): bool
    {
        return $this->shuffle;
    }

    /**
     * @return bool|null Лицом вверх.
     */
    public function getFaceUp(): ?bool
    {
        return $this->faceUp;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля секции.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'min' => $this->min,
            'max' => $this->max,
            'cardTypes' => $this->cardTypes,
            'excludeCardTypes' => $this->excludeCardTypes,
            'fieldFilters' => $this->fieldFilters,
            'maxCopies' => $this->maxCopies,
            'targetZone' => $this->targetZone,
            'shuffle' => $this->shuffle,
            'faceUp' => $this->faceUp,
        ];
    }
}
