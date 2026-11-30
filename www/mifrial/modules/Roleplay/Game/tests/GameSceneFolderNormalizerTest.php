<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameSceneFolderNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Нормализация кодов папок сцен.
 */
final class GameSceneFolderNormalizerTest extends TestCase
{
    /**
     * Код приводится к нижнему регистру и схлопывает пробелы.
     *
     * @return void
     */
    public function testNormalizeCode(): void
    {
        $normalizer = new GameSceneFolderNormalizer();

        self::assertSame('торговцы ирвинга', $normalizer->normalizeCode('  Торговцы   Ирвинга  '));
    }

    /**
     * Пустой и слишком длинный код отвергаются.
     *
     * @return void
     */
    public function testRejectsBadCode(): void
    {
        $normalizer = new GameSceneFolderNormalizer();
        foreach (['', '   ', str_repeat('а', 65)] as $rawCode) {
            try {
                $normalizer->normalizeCode($rawCode);
                self::fail('Expected INVALID_PARAMS');
            } catch (ActionException $exception) {
                self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
            }
        }
    }
}
