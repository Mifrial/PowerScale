<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameBestiarySpawnHttp;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Нормализация имён спавна: пустая строка — маска для своей позиции.
 */
final class GameBestiarySpawnHttpTest extends TestCase
{
    /**
     * Пустые имена сохраняют позиции и становятся маской «Имя #N».
     *
     * @return void
     */
    public function testEmptyNamesKeepPositions(): void
    {
        self::assertSame(
            ['Вожак', '', '', 'Страж'],
            $this->assertNames(['  Вожак  ', '', '   ', 'Страж']),
        );
    }

    /**
     * Нестроковое имя по-прежнему отвергается.
     *
     * @return void
     */
    public function testNonStringNameIsRejected(): void
    {
        $this->expectException(ActionException::class);
        $this->expectExceptionMessage('Invalid parameter: names');

        $this->assertNames(['Вожак', 7]);
    }

    /**
     * Вызывает приватную нормализацию имён без конструктора сценария.
     *
     * @param array<mixed> $names Ввод.
     *
     * @return array<int, string> Имена.
     */
    private function assertNames(array $names): array
    {
        $reflection = new ReflectionClass(GameBestiarySpawnHttp::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('assertNames');

        /** @var array<int, string> $result */
        $result = $method->invoke($service, $names);

        return $result;
    }
}
