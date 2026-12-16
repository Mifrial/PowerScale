<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Enum\CardImageMode;
use Mifrial\Core\Kernel\Value\JsonObject;

/**
 * Параметры показа основной картинки карты: режим и трансформации по режимам.
 */
final class CardImageDisplay
{
    /**
     * Создаёт параметры показа картинки.
     *
     * @param CardImageMode $mode Активный режим.
     * @param CardImageTransform $full Трансформация полноразмерного режима.
     * @param CardImageTransform $art Трансформация режима зоны арта.
     *
     * @return void
     */
    private function __construct(
        private readonly CardImageMode $mode,
        private readonly CardImageTransform $full,
        private readonly CardImageTransform $art,
    ) {
    }

    /**
     * Значения по умолчанию: полноразмерный режим без сдвига.
     *
     * @return self Параметры.
     */
    public static function default(): self
    {
        return new self(
            CardImageMode::FULL,
            new CardImageTransform(1.0, 0.0, 0.0),
            new CardImageTransform(1.0, 0.0, 0.0),
        );
    }

    /**
     * Разбирает сохранённое или входное значение с проверкой границ.
     *
     * @param mixed $raw Сырое значение imageDisplay.
     *
     * @return self|null Параметры или null при ошибке.
     */
    public static function fromNormalized(mixed $raw): ?self
    {
        $raw = JsonObject::unwrapValue($raw);
        if ($raw === null || $raw === []) {
            return self::default();
        }

        if (!is_array($raw) || array_is_list($raw)) {
            return null;
        }

        foreach (array_keys($raw) as $key) {
            if (!in_array($key, ['mode', 'transforms'], true)) {
                return null;
            }
        }

        $mode = self::parseMode($raw['mode'] ?? CardImageMode::FULL->value);
        if ($mode === null) {
            return null;
        }

        $transforms = $raw['transforms'] ?? [];
        if (!is_array($transforms) || ($transforms !== [] && array_is_list($transforms))) {
            return null;
        }

        $full = self::parseTransformMap($transforms, CardImageMode::FULL);
        $art = self::parseTransformMap($transforms, CardImageMode::ART);
        if ($full === null || $art === null) {
            return null;
        }

        return new self($mode, $full, $art);
    }

    /**
     * Активный режим.
     *
     * @return CardImageMode Режим.
     */
    public function getMode(): CardImageMode
    {
        return $this->mode;
    }

    /**
     * Трансформация для режима.
     *
     * @param CardImageMode $mode Режим.
     *
     * @return CardImageTransform Трансформация.
     */
    public function getTransform(CardImageMode $mode): CardImageTransform
    {
        return $mode === CardImageMode::ART ? $this->art : $this->full;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля параметров.
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode->value,
            'transforms' => [
                'full' => $this->full->toArray(),
                'art' => $this->art->toArray(),
            ],
        ];
    }

    /**
     * Разбирает режим.
     *
     * @param mixed $raw Значение.
     *
     * @return CardImageMode|null Режим или null.
     */
    private static function parseMode(mixed $raw): ?CardImageMode
    {
        if (!is_string($raw)) {
            return null;
        }

        return CardImageMode::tryFrom($raw);
    }

    /**
     * Разбирает карту трансформаций для режима.
     *
     * @param array<string|int, mixed> $transforms Карта transforms.
     * @param CardImageMode $mode Режим.
     *
     * @return CardImageTransform|null Трансформация или null.
     */
    private static function parseTransformMap(array $transforms, CardImageMode $mode): ?CardImageTransform
    {
        foreach (array_keys($transforms) as $key) {
            if (!in_array($key, ['full', 'art'], true)) {
                return null;
            }
        }

        if (!array_key_exists($mode->value, $transforms)) {
            return new CardImageTransform(1.0, 0.0, 0.0);
        }

        return self::parseTransform($transforms[$mode->value]);
    }

    /**
     * Разбирает одну трансформацию.
     *
     * @param mixed $raw Значение.
     *
     * @return CardImageTransform|null Трансформация или null.
     */
    private static function parseTransform(mixed $raw): ?CardImageTransform
    {
        if (!is_array($raw) || array_is_list($raw)) {
            return null;
        }

        foreach (array_keys($raw) as $key) {
            if (!in_array($key, ['scale', 'x', 'y'], true)) {
                return null;
            }
        }

        $scale = self::parseNumber(
            $raw['scale'] ?? 1.0,
            CardDefinitionLimits::IMAGE_SCALE_MIN,
            CardDefinitionLimits::IMAGE_SCALE_MAX,
        );
        $x = self::parseNumber(
            $raw['x'] ?? 0.0,
            CardDefinitionLimits::IMAGE_OFFSET_MIN,
            CardDefinitionLimits::IMAGE_OFFSET_MAX,
        );
        $y = self::parseNumber(
            $raw['y'] ?? 0.0,
            CardDefinitionLimits::IMAGE_OFFSET_MIN,
            CardDefinitionLimits::IMAGE_OFFSET_MAX,
        );
        if ($scale === null || $x === null || $y === null) {
            return null;
        }

        return new CardImageTransform($scale, $x, $y);
    }

    /**
     * Разбирает конечное число в границах.
     *
     * @param mixed $raw Значение.
     * @param float $min Минимум.
     * @param float $max Максимум.
     *
     * @return float|null Число или null.
     */
    private static function parseNumber(mixed $raw, float $min, float $max): ?float
    {
        if ((!is_int($raw) && !is_float($raw)) || !is_finite((float) $raw)) {
            return null;
        }

        $value = (float) $raw;

        return $value < $min || $value > $max ? null : $value;
    }
}
