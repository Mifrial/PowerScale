<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

/**
 * Детерминированный подбор свободного цвета тега NPC.
 */
final class GameNpcTagColorPalette
{
    /**
     * Цвет, который подставляется, если карта games вернула код без оттенка.
     */
    public const FALLBACK_COLOR = '#000000';

    /**
     * @var array<int, string> Заранее подобранные контрастные оттенки.
     */
    private const PALETTE = [
        '#42B883', '#3B82F6', '#F59E0B', '#EF4444', '#8B5CF6', '#14B8A6',
        '#EC4899', '#6366F1', '#84CC16', '#F97316', '#06B6D4', '#A855F7',
    ];

    private const GOLDEN_ANGLE = 137.50776405003785;

    /**
     * Возвращает первый свободный оттенок для кода.
     *
     * @param string $code Код тега.
     * @param array<int, string> $usedColors Уже занятые в игре оттенки.
     *
     * @return string Цвет в формате `#RRGGBB` upper case.
     */
    public function pickFree(string $code, array $usedColors): string
    {
        $used = array_fill_keys(array_map('strtoupper', $usedColors), true);
        $count = count(self::PALETTE);
        $start = ((int) hexdec(hash('crc32b', $code))) % $count;

        for ($offset = 0; $offset < $count; $offset++) {
            $candidate = self::PALETTE[($start + $offset) % $count];
            if (!isset($used[$candidate])) {
                return $candidate;
            }
        }

        $index = (int) hexdec(hash('crc32b', $code));
        while (true) {
            $candidate = $this->makeHslColor($index++);
            if (!isset($used[$candidate])) {
                return $candidate;
            }
        }
    }

    /**
     * Строит оттенок «золотого угла» с заданным индексом.
     *
     * @param int $index Порядковый номер оттенка.
     *
     * @return string Цвет в формате `#RRGGBB` upper case.
     */
    private function makeHslColor(int $index): string
    {
        $hue = fmod($index * self::GOLDEN_ANGLE, 360.0);
        $chroma = (1 - abs(2 * 0.48 - 1)) * 0.62;
        $secondary = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $match = 0.48 - $chroma / 2;
        $sector = (int) floor($hue / 60);
        $channels = match ($sector) {
            0 => [$chroma, $secondary, 0.0],
            1 => [$secondary, $chroma, 0.0],
            2 => [0.0, $chroma, $secondary],
            3 => [0.0, $secondary, $chroma],
            4 => [$secondary, 0.0, $chroma],
            default => [$chroma, 0.0, $secondary],
        };
        $bytes = array_map(
            static fn (float $channel): int => (int) round(($channel + $match) * 255),
            $channels,
        );

        return sprintf('#%02X%02X%02X', $bytes[0], $bytes[1], $bytes[2]);
    }
}
