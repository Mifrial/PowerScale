<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapFolderNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Нормализация кодов папок библиотеки карт.
 */
final class MapFolderNormalizerTest extends TestCase
{
    /**
     * Код приводится к нижнему регистру и схлопывает пробелы.
     *
     * @return void
     */
    public function testNormalizeCode(): void
    {
        $normalizer = new MapFolderNormalizer();

        self::assertSame('торговцы ирвинга', $normalizer->normalizeCode('  Торговцы   Ирвинга  '));
    }

    /**
     * Пустой и слишком длинный код отвергаются.
     *
     * @return void
     */
    public function testRejectsBadCode(): void
    {
        $normalizer = new MapFolderNormalizer();
        foreach (['', '   ', str_repeat('а', 65)] as $rawCode) {
            try {
                $normalizer->normalizeCode($rawCode);
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Пустая строка в фильтре — корень, дубли убираются, не-строки отвергаются.
     *
     * @return void
     */
    public function testNormalizeCodes(): void
    {
        $normalizer = new MapFolderNormalizer();
        self::assertSame(['', 'торговцы', 'руины'], $normalizer->normalizeCodes([
            '',
            '  ТОРГОВЦЫ  ',
            'торговцы',
            'Руины',
        ]));

        $this->expectException(MapInvalidException::class);
        $normalizer->normalizeCodes([42]);
    }
}
