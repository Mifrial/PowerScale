<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec;

/**
 * Пороги последствий увечья.
 *
 * Грани броска проверки на увечье после сброса преимуществ: 6 — самая тяжёлая,
 * 5 и 4 — ступени ниже. Флаги вычисляются по числу граней и порогам:
 * `lethal = sixes ≥ lethal_sixes`,
 * `permanent = sixes ≥ permanent_sixes && fives ≥ permanent_fives`,
 * `disfiguring = sixes ≥ disfiguring_sixes && fours ≥ disfiguring_fours`.
 */
final class MaimThresholds
{
    public const LETHAL_SIXES = 'lethal_sixes';

    public const PERMANENT_SIXES = 'permanent_sixes';

    public const PERMANENT_FIVES = 'permanent_fives';

    public const DISFIGURING_SIXES = 'disfiguring_sixes';

    public const DISFIGURING_FOURS = 'disfiguring_fours';

    public const LETHAL_FAILURE = 'lethal_failure';

    /**
     * Создаёт пороги.
     *
     * @param int $lethalSixes Шестёрки для смертельного увечья.
     * @param int $permanentSixes Шестёрки для постоянного увечья.
     * @param int $permanentFives Пятёрки для постоянного увечья.
     * @param int $disfiguringSixes Шестёрки для обезображивающего увечья.
     * @param int $disfiguringFours Четвёрки для обезображивающего увечья.
     * @param ?int $lethalFailure Провал проверки, начиная с которого увечье смертельно.
     *
     * @return void
     */
    public function __construct(
        private readonly int $lethalSixes,
        private readonly int $permanentSixes,
        private readonly int $permanentFives,
        private readonly int $disfiguringSixes,
        private readonly int $disfiguringFours,
        private readonly ?int $lethalFailure = null,
    ) {
    }

    /**
     * Пороги по умолчанию: поведение ревизий до появления поля.
     *
     * @return self Пороги.
     */
    public static function defaults(): self
    {
        return new self(3, 2, 1, 2, 1);
    }

    /**
     * Сдвигает названные пороги.
     *
     * @param array<string, int> $deltas Имя порога → сдвиг.
     *
     * @return self Новые пороги.
     */
    public function with(array $deltas): self
    {
        if ($deltas === []) {
            return $this;
        }

        return new self(
            $this->lethalSixes + ($deltas[self::LETHAL_SIXES] ?? 0),
            $this->permanentSixes + ($deltas[self::PERMANENT_SIXES] ?? 0),
            $this->permanentFives + ($deltas[self::PERMANENT_FIVES] ?? 0),
            $this->disfiguringSixes + ($deltas[self::DISFIGURING_SIXES] ?? 0),
            $this->disfiguringFours + ($deltas[self::DISFIGURING_FOURS] ?? 0),
            $this->lethalFailure,
        );
    }

    /**
     * Пороги как документ спеки.
     *
     * @return array<string, int> Поля.
     */
    public function toArray(): array
    {
        $document = [
            self::LETHAL_SIXES => $this->lethalSixes,
            self::PERMANENT_SIXES => $this->permanentSixes,
            self::PERMANENT_FIVES => $this->permanentFives,
            self::DISFIGURING_SIXES => $this->disfiguringSixes,
            self::DISFIGURING_FOURS => $this->disfiguringFours,
        ];
        if ($this->lethalFailure !== null) {
            $document[self::LETHAL_FAILURE] = $this->lethalFailure;
        }

        return $document;
    }

    /**
     * Имена известных порогов.
     *
     * @return array<int, string> Коды.
     */
    public static function names(): array
    {
        return [
            self::LETHAL_SIXES,
            self::PERMANENT_SIXES,
            self::PERMANENT_FIVES,
            self::DISFIGURING_SIXES,
            self::DISFIGURING_FOURS,
        ];
    }

    /**
     * Шестёрки для смертельного увечья.
     *
     * @return int Значение.
     */
    public function getLethalSixes(): int
    {
        return $this->lethalSixes;
    }

    /**
     * Шестёрки для постоянного увечья.
     *
     * @return int Значение.
     */
    public function getPermanentSixes(): int
    {
        return $this->permanentSixes;
    }

    /**
     * Пятёрки для постоянного увечья.
     *
     * @return int Значение.
     */
    public function getPermanentFives(): int
    {
        return $this->permanentFives;
    }

    /**
     * Шестёрки для обезображивающего увечья.
     *
     * @return int Значение.
     */
    public function getDisfiguringSixes(): int
    {
        return $this->disfiguringSixes;
    }

    /**
     * Четвёрки для обезображивающего увечья.
     *
     * @return int Значение.
     */
    public function getDisfiguringFours(): int
    {
        return $this->disfiguringFours;
    }

    /**
     * Провал проверки, начиная с которого увечье смертельно.
     *
     * @return ?int Значение или null — старое правило по шестёркам.
     */
    public function getLethalFailure(): ?int
    {
        return $this->lethalFailure;
    }
}
