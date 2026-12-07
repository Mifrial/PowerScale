<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapDecor;

/**
 * Строгий разбор визуального декора строки карты: лента и область.
 */
final class MapDecorValues
{
    /**
     * Ключи декора ленты.
     */
    private const LINE_KEYS = ['water', 'road', 'flow', 'fillOpacity', 'depth', 'depthWidth'];

    /**
     * Ключи декора области.
     */
    private const AREA_KEYS = ['fillOpacity', 'set', 'density', 'scale', 'jitter', 'seed', 'seeding'];

    /**
     * Ключи засева области.
     */
    private const SEEDING_KEYS = [
        'sprites',
        'density',
        'scaleMin',
        'scaleMax',
        'clump',
        'jitter',
        'seed',
        'shadow',
        'avoidLines',
    ];

    /**
     * Визуальный декор ленты.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<string, mixed> Декор; пусто — без декора.
     *
     * @throws MapInvalidException Если форма неверна.
     */
    public static function decor(mixed $value): array
    {
        if ($value === null || $value === []) {
            return [];
        }

        if (!is_array($value)) {
            throw new MapInvalidException('Map line decor is invalid');
        }

        self::assertKeys($value, self::LINE_KEYS, 'Map line decor has an unknown key');
        $decor = [...self::lineNumbers($value), ...self::lineFlags($value)];
        $flow = $value['flow'] ?? null;
        if ($flow === null) {
            return $decor;
        }

        if (!is_array($flow)) {
            throw new MapInvalidException('Map line flow is invalid');
        }

        $decor['flow'] = self::flow($flow);

        return $decor;
    }

    /**
     * Визуальный декор области.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<string, mixed> Декор; пусто — без декора.
     *
     * @throws MapInvalidException Если форма неверна.
     */
    public static function areaDecor(mixed $value): array
    {
        if ($value === null || $value === []) {
            return [];
        }

        if (!is_array($value)) {
            throw new MapInvalidException('Map area decor is invalid');
        }

        self::assertKeys($value, self::AREA_KEYS, 'Map area decor has an unknown key');
        $decor = [];
        if (array_key_exists('fillOpacity', $value)) {
            $decor['fillOpacity'] = self::decorInt($value['fillOpacity'], 0, 100);
        }

        $set = $value['set'] ?? null;
        if ($set === null) {
            if (array_key_exists('seeding', $value)) {
                $decor['seeding'] = self::areaSeeding($value['seeding']);
            }
            // Без набора допустимы только заливка и засев: остальные поля
            // описывают символы, которых в таком декоре нет.
            foreach (array_keys($value) as $key) {
                if ($key !== 'fillOpacity' && $key !== 'seeding') {
                    throw new MapInvalidException('Map area decor has settings without a set');
                }
            }

            return $decor;
        }

        $decor = self::areaSet($set, $value, $decor);
        if (array_key_exists('seeding', $value)) {
            $decor['seeding'] = self::areaSeeding($value['seeding']);
        }

        return $decor;
    }

    /**
     * Засев области спрайтами.
     *
     * @param mixed $value Значение из строки.
     *
     * @return array<string, mixed> Засев.
     *
     * @throws MapInvalidException Если форма неверна.
     */
    private static function areaSeeding(mixed $value): array
    {
        if (!is_array($value)) {
            throw new MapInvalidException('Map area seeding is invalid');
        }

        self::assertKeys($value, self::SEEDING_KEYS, 'Map area seeding has an unknown key');
        $sprites = $value['sprites'] ?? null;
        if (!is_array($sprites) || $sprites === [] || count($sprites) > MapDecor::SEEDING_SPRITES_MAX) {
            throw new MapInvalidException('Map area seeding sprites are invalid');
        }

        $list = [];
        foreach ($sprites as $sprite) {
            if (!is_array($sprite)) {
                throw new MapInvalidException('Map area seeding sprite is invalid');
            }

            self::assertKeys($sprite, ['code', 'share'], 'Map area seeding sprite has an unknown key');
            $code = $sprite['code'] ?? null;
            if (!is_string($code) || preg_match('/^[a-z][a-z0-9._-]{0,63}$/', $code) !== 1) {
                throw new MapInvalidException('Map area seeding sprite code is invalid');
            }

            $share = self::decorInt($sprite['share'] ?? 1, 1, 100);
            $list[] = ['code' => $code, 'share' => $share];
        }

        $scaleMin = self::decorInt($value['scaleMin'] ?? 45, MapDecor::SCALE_MIN, MapDecor::SCALE_MAX);
        $scaleMax = self::decorInt($value['scaleMax'] ?? 85, MapDecor::SCALE_MIN, MapDecor::SCALE_MAX);
        if ($scaleMax < $scaleMin) {
            throw new MapInvalidException('Map area seeding scale is invalid');
        }

        $shadow = $value['shadow'] ?? 'edge';
        if (!is_string($shadow) || !in_array($shadow, MapDecor::SEEDING_SHADOWS, true)) {
            throw new MapInvalidException('Map area seeding shadow is invalid');
        }

        $avoidLines = $value['avoidLines'] ?? true;
        if (!is_bool($avoidLines)) {
            throw new MapInvalidException('Map area seeding avoidLines is invalid');
        }

        return [
            'sprites' => $list,
            'density' => self::decorInt($value['density'] ?? 115, 1, MapDecor::SEEDING_DENSITY_MAX),
            'scaleMin' => $scaleMin,
            'scaleMax' => $scaleMax,
            'clump' => self::decorInt($value['clump'] ?? 65, 0, 100),
            'jitter' => self::decorInt($value['jitter'] ?? 90, 0, 100),
            'seed' => self::decorInt($value['seed'] ?? 0, 0, MapDecor::SEED_MAX),
            'shadow' => $shadow,
            'avoidLines' => $avoidLines,
        ];
    }

    /**
     * Флаги ленты: водоток и покрытие дороги.
     *
     * @param array<string, mixed> $value Значение из строки.
     *
     * @return array{water?: bool, road?: string} Флаги декора.
     *
     * @throws MapInvalidException Если значение неверно.
     */
    private static function lineFlags(array $value): array
    {
        $flags = [];
        if (array_key_exists('water', $value)) {
            $water = $value['water'];
            if (!is_bool($water)) {
                throw new MapInvalidException('Map line water flag is invalid');
            }

            $flags['water'] = $water;
        }

        if (array_key_exists('road', $value)) {
            $road = $value['road'];
            if (!is_string($road) || !in_array($road, MapDecor::ROADS, true)) {
                throw new MapInvalidException('Map line road type is invalid');
            }

            $flags['road'] = $road;
        }

        return $flags;
    }

    /**
     * Числовые поля декора ленты.
     *
     * @param array<string, mixed> $value Значение из строки.
     *
     * @return array<string, int> Поля.
     *
     * @throws MapInvalidException Если значение неверно.
     */
    private static function lineNumbers(array $value): array
    {
        $decor = [];
        if (array_key_exists('fillOpacity', $value)) {
            $decor['fillOpacity'] = self::decorInt($value['fillOpacity'], 0, 100);
        }

        if (array_key_exists('depth', $value)) {
            $decor['depth'] = self::decorInt($value['depth'], 0, 100);
        }

        if (array_key_exists('depthWidth', $value)) {
            $decor['depthWidth'] = self::decorInt($value['depthWidth'], 20, 100);
        }

        return $decor;
    }

    /**
     * Течение ленты.
     *
     * @param array<string, mixed> $flow Значение из строки.
     *
     * @return array{enabled: bool, speed: int, density: int, opacity: int, color: string, direction: int, seed: int} Течение.
     *
     * @throws MapInvalidException Если значение неверно.
     */
    private static function flow(array $flow): array
    {
        $enabled = $flow['enabled'] ?? false;
        if (!is_bool($enabled)) {
            throw new MapInvalidException('Map line flow enabled is invalid');
        }

        $direction = self::decorInt($flow['direction'] ?? 1, -1, 1);
        if ($direction === 0) {
            throw new MapInvalidException('Map line flow direction is invalid');
        }

        $color = $flow['color'] ?? '#ffffff';
        if (!is_string($color) || preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
            throw new MapInvalidException('Map line flow color is invalid');
        }

        return [
            'enabled' => $enabled,
            'speed' => self::decorInt($flow['speed'] ?? 40, 1, 600),
            'density' => self::decorInt($flow['density'] ?? 50, 0, 100),
            'opacity' => self::decorInt($flow['opacity'] ?? 18, 0, 100),
            'color' => $color,
            'direction' => $direction,
            'seed' => self::decorInt($flow['seed'] ?? 0, 0, 1000000),
        ];
    }

    /**
     * Набор декора области с его полями.
     *
     * @param mixed $set Значение набора.
     * @param array<string, mixed> $value Значение из строки.
     * @param array<string, mixed> $decor Уже собранный декор.
     *
     * @return array<string, mixed> Декор.
     *
     * @throws MapInvalidException Если набор или поля неверны.
     */
    private static function areaSet(mixed $set, array $value, array $decor): array
    {
        if (!is_string($set) || !in_array($set, MapDecor::SETS, true)) {
            throw new MapInvalidException('Map area decor set is invalid');
        }

        $decor['set'] = $set;
        $ranges = [
            'density' => [0, MapDecor::DENSITY_MAX],
            'scale' => [MapDecor::SCALE_MIN, MapDecor::SCALE_MAX],
            'jitter' => [0, MapDecor::JITTER_MAX],
            'seed' => [0, MapDecor::SEED_MAX],
        ];
        foreach ($ranges as $key => [$min, $max]) {
            if (array_key_exists($key, $value)) {
                $decor[$key] = self::decorInt($value[$key], $min, $max);
            }
        }

        return $decor;
    }

    /**
     * Проверяет, что в декоре нет неизвестных ключей.
     *
     * @param array<string, mixed> $value Значение из строки.
     * @param array<int, string> $allowed Допустимые ключи.
     * @param string $message Текст ошибки.
     *
     * @return void
     *
     * @throws MapInvalidException Если ключ неизвестен.
     */
    private static function assertKeys(array $value, array $allowed, string $message): void
    {
        foreach (array_keys($value) as $unknown) {
            if (!in_array($unknown, $allowed, true)) {
                throw new MapInvalidException($message);
            }
        }
    }

    /**
     * Целое декора в диапазоне.
     *
     * @param mixed $value Значение.
     * @param int $min Минимум.
     * @param int $max Максимум.
     *
     * @return int Значение.
     *
     * @throws MapInvalidException Если значение неверно.
     */
    private static function decorInt(mixed $value, int $min, int $max): int
    {
        $int = MapValues::intValue($value);
        if ($int === null || $int < $min || $int > $max) {
            throw new MapInvalidException('Map line flow value is invalid');
        }

        return $int;
    }
}
