<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Value\ThemeSeeds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeSeedsTest extends TestCase
{
    /**
     * Полный seed нормализуется и идёт в каноническом порядке.
     *
     * @return void
     */
    public function testFullSeedIsCanonicalized(): void
    {
        $seeds = ThemeSeeds::fromNormalized([
            'tint' => '#f9dcec',
            'surface' => '#fdf2f8',
            'mode' => 'light',
            'primary' => '#bd1577',
            'secondary' => '#7b4bb7',
            'schemaVersion' => 1,
        ]);

        self::assertSame([
            'schemaVersion' => 1,
            'mode' => 'light',
            'primary' => '#BD1577',
            'surface' => '#FDF2F8',
            'secondary' => '#7B4BB7',
            'tint' => '#F9DCEC',
        ], $seeds->toArray());
    }

    /**
     * Минимальный seed не пишет отсутствующие опциональные ключи.
     *
     * @return void
     */
    public function testMinimalSeedOmitsOptionalKeys(): void
    {
        $seeds = ThemeSeeds::fromNormalized([
            'schemaVersion' => 1,
            'mode' => 'dark',
            'primary' => '#000001',
            'surface' => '#FFFFFF',
        ]);

        self::assertSame([
            'schemaVersion' => 1,
            'mode' => 'dark',
            'primary' => '#000001',
            'surface' => '#FFFFFF',
        ], $seeds->toArray());
        self::assertArrayNotHasKey('secondary', $seeds->toArray());
        self::assertArrayNotHasKey('tint', $seeds->toArray());
    }

    /**
     * Некорректная форма, версия, режим и цвета отвергаются.
     *
     * @param mixed $seed Кандидат.
     *
     * @return void
     */
    #[DataProvider('invalidSeedProvider')]
    public function testRejectsInvalidSeed(mixed $seed): void
    {
        $this->expectException(ThemeInvalidException::class);
        ThemeSeeds::fromNormalized($seed);
    }

    /**
     * Недопустимые seed-значения.
     *
     * @return array<string, array{0: mixed}> Наборы.
     */
    public static function invalidSeedProvider(): array
    {
        return [
            'not array' => ['x'],
            'null' => [null],
            'list' => [[1, 2, 3]],
            'empty array' => [[]],
            'extra key' => [self::with('accent', '#123456')],
            'missing schemaVersion' => [self::without('schemaVersion')],
            'missing mode' => [self::without('mode')],
            'missing primary' => [self::without('primary')],
            'missing surface' => [self::without('surface')],
            'schemaVersion 2' => [self::with('schemaVersion', 2)],
            'schemaVersion string' => [self::with('schemaVersion', '1')],
            'schemaVersion null' => [self::with('schemaVersion', null)],
            'mode system' => [self::with('mode', 'system')],
            'mode Light' => [self::with('mode', 'Light')],
            'mode null' => [self::with('mode', null)],
            'short hex' => [self::with('primary', '#fff')],
            'named color' => [self::with('primary', 'red')],
            'bad hex digit' => [self::with('surface', '#12345g')],
            'hex int' => [self::with('surface', 123456)],
            'hex null' => [self::with('surface', null)],
            'secondary null' => [self::with('secondary', null)],
            'tint null' => [self::with('tint', null)],
            'secondary int' => [self::with('secondary', 123)],
        ];
    }

    /**
     * Валидный seed набора.
     *
     * @return array<string, mixed> Seed.
     */
    private static function validSeed(): array
    {
        return [
            'schemaVersion' => 1,
            'mode' => 'light',
            'primary' => '#BD1577',
            'surface' => '#FDF2F8',
        ];
    }

    /**
     * Валидный seed с заменённым ключом.
     *
     * @param string $key Ключ.
     * @param mixed $value Значение.
     *
     * @return array<string, mixed> Seed.
     */
    private static function with(string $key, mixed $value): array
    {
        return [...self::validSeed(), $key => $value];
    }

    /**
     * Валидный seed без ключа.
     *
     * @param string $key Ключ.
     *
     * @return array<string, mixed> Seed.
     */
    private static function without(string $key): array
    {
        $seed = self::validSeed();
        unset($seed[$key]);

        return $seed;
    }
}
