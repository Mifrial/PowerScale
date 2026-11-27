<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameNpcFolderNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Нормализация кодов папок NPC и фильтра по папкам.
 */
final class GameNpcFolderNormalizerTest extends TestCase
{
    /**
     * Код приводится к нижнему регистру и схлопывает пробелы.
     *
     * @return void
     */
    public function testNormalizeCode(): void
    {
        $normalizer = new GameNpcFolderNormalizer();

        self::assertSame('торговцы ирвинга', $normalizer->normalizeCode('  Торговцы   Ирвинга  '));
    }

    /**
     * Пустой и слишком длинный код отвергаются.
     *
     * @return void
     */
    public function testRejectsBadCode(): void
    {
        $normalizer = new GameNpcFolderNormalizer();
        foreach (['', '   ', str_repeat('а', 65)] as $rawCode) {
            try {
                $normalizer->normalizeCode($rawCode);
                self::fail('Expected INVALID_PARAMS');
            } catch (ActionException $exception) {
                self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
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
        $normalizer = new GameNpcFolderNormalizer();
        self::assertSame(['', 'торговцы', 'руины'], $normalizer->normalizeCodes([
            '',
            '  ТОРГОВЦЫ  ',
            'торговцы',
            'Руины',
        ]));

        $this->expectException(ActionException::class);
        $normalizer->normalizeCodes([42]);
    }
}
