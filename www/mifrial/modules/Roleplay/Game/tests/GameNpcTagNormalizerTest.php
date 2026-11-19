<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameNpcTagNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Нормализация тегов и LIKE-шаблонов.
 */
final class GameNpcTagNormalizerTest extends TestCase
{
    /**
     * trim, регистр, двойные пробелы, пустые значения и дубли.
     *
     * @return void
     */
    public function testNormalizeCollapsesAndDeduplicates(): void
    {
        $tags = (new GameNpcTagNormalizer())->normalize([
            '  Торговец   Ирвинг  ',
            '',
            '   ',
            'торговец ирвинг',
            'Информатор',
        ]);

        self::assertSame([
            ['code' => 'торговец ирвинг', 'label' => 'Торговец   Ирвинг'],
            ['code' => 'информатор', 'label' => 'Информатор'],
        ], $tags);
    }

    /**
     * Слишком длинный тег и не-строка отвергаются до записи.
     *
     * @return void
     */
    public function testRejectsInvalidTags(): void
    {
        $normalizer = new GameNpcTagNormalizer();
        try {
            $normalizer->normalize([str_repeat('а', 256)]);
            self::fail('Expected INVALID_PARAMS');
        } catch (ActionException $exception) {
            self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
        }

        $this->expectException(ActionException::class);
        $normalizer->normalize([123]);
    }

    /**
     * Подстановочные символы экранируются и для code, и для label.
     *
     * @return void
     */
    public function testLikePatternEscapesWildcards(): void
    {
        $normalizer = new GameNpcTagNormalizer();
        self::assertSame('%50\%\_off%', $normalizer->likePattern('50%_off'));
        self::assertSame('%A\_B%', $normalizer->labelLikePattern('A_B'));
        self::assertSame('%торговец%', $normalizer->likePattern(' ТОРГОВЕЦ '));
    }

    /**
     * HEX-цвет приводится к upper case; остальное отвергается.
     *
     * @return void
     */
    public function testNormalizeColorAcceptsHexAndUppercases(): void
    {
        $normalizer = new GameNpcTagNormalizer();
        self::assertSame('#42B883', $normalizer->normalizeColor('#42b883'));
        self::assertSame('#000000', $normalizer->normalizeColor('#000000'));

        foreach (['42B883', '#12345', '#GGGGGG', '#1234567', 123, null] as $invalid) {
            try {
                $normalizer->normalizeColor($invalid);
                self::fail('Expected INVALID_PARAMS');
            } catch (ActionException $exception) {
                self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
            }
        }
    }
}
