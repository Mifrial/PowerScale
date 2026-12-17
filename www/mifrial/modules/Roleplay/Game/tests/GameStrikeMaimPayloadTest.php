<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameStrikeChat;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Проверка на увечье: знак текста и форма вложения.
 */
final class GameStrikeMaimPayloadTest extends TestCase
{
    /**
     * Отрицательный рейтинг — увечье, неотрицательный — увечья нет.
     *
     * @return void
     */
    public function testMaimTextSign(): void
    {
        $subject = (new ReflectionClass(GameStrikeChat::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(GameStrikeChat::class, 'maimText');
        $method->setAccessible(true);

        self::assertSame('Цель получает временное увечье с силой 2.', $method->invoke($subject, 'Цель', 2));
        self::assertSame('Цель получает постоянное увечье с силой 2.', $method->invoke($subject, 'Цель', 2, true));
        self::assertSame('Цель получает смертельное увечье с силой 2.', $method->invoke($subject, 'Цель', 2, false, true));
        self::assertSame('Цель не получает увечье.', $method->invoke($subject, 'Цель', 0));
        self::assertSame('Цель не получает увечье.', $method->invoke($subject, 'Цель', -3));
    }

    /**
     * Отрицательный рейтинг даёт общую форму `{injury, damageTypeName}`.
     *
     * @return void
     */
    public function testMaimPayloadShape(): void
    {
        $roll = ['rating' => -2, 'difficulty' => ['base' => 2, 'size' => 0]];

        $payload = $this->payload($roll);

        self::assertSame(2, $payload['details']['injury']['strength']);
        self::assertSame(-2, $payload['details']['injury']['rating']);
        self::assertSame(2, $payload['details']['injury']['difficulty']);
        self::assertSame('Огонь', $payload['details']['damageTypeName']);
        self::assertSame('Цель получает временное увечье с силой 2.', $payload['text']);
    }

    /**
     * Без увечья сила нулевая, но форма вложения та же.
     *
     * @return void
     */
    public function testMaimPayloadWithoutInjury(): void
    {
        $payload = $this->payload(['rating' => 1, 'difficulty' => ['base' => 1, 'size' => 0]]);

        self::assertSame(0, $payload['details']['injury']['strength']);
        self::assertSame('Цель не получает увечье.', $payload['text']);
    }

    /**
     * Постоянное увечье берётся из `injury` броска: текст и флаги.
     *
     * @return void
     */
    public function testMaimPayloadUsesInjuryFlags(): void
    {
        $roll = [
            'rating' => -2,
            'difficulty' => ['base' => 2, 'size' => 0],
            'injury' => [
                'strength' => 2,
                'permanent' => true,
                'temporary' => false,
                'lethal' => true,
                'disfiguring' => false,
            ],
        ];

        $payload = $this->payload($roll);

        self::assertSame('Цель получает смертельное увечье с силой 2.', $payload['text']);
        self::assertTrue($payload['details']['injury']['permanent']);
        self::assertFalse($payload['details']['injury']['temporary']);
        self::assertTrue($payload['details']['injury']['lethal']);
    }

    /**
     * Проверка смерти доезжает до вложения.
     *
     * @return void
     */
    public function testMaimPayloadCarriesDeath(): void
    {
        $roll = [
            'rating' => -8,
            'difficulty' => ['base' => 8, 'size' => -1],
            'injury' => ['strength' => 8, 'lethal' => true, 'permanent' => false],
            'death' => ['roll' => ['base' => 1, 'size' => -1, 'success' => false], 'died' => true],
        ];

        $payload = $this->payload($roll);

        self::assertTrue($payload['details']['death']['died']);
        self::assertFalse($payload['details']['death']['roll']['success']);
        self::assertTrue($payload['death']['died']);
        self::assertSame($roll['death']['roll'], $payload['death']['roll']);
        self::assertSame('Цель погибает от смертельного увечья.', $payload['death']['text']);
    }

    /**
     * Выживший после проверки на смерть озвучивается отдельно.
     *
     * @return void
     */
    public function testMaimPayloadDeathSurvivedText(): void
    {
        $roll = [
            'rating' => -8,
            'difficulty' => ['base' => 8, 'size' => -1],
            'injury' => ['strength' => 8, 'lethal' => true, 'permanent' => false],
            'death' => ['roll' => ['base' => 2, 'size' => -1, 'success' => true], 'died' => false],
        ];

        $payload = $this->payload($roll);

        self::assertFalse($payload['death']['died']);
        self::assertSame('Цель выживает, несмотря на смертельное увечье.', $payload['death']['text']);
    }

    /**
     * @param array<string, mixed> $roll Бросок проверки.
     *
     * @return array<string, mixed> Вложение.
     */
    private function payload(array $roll): array
    {
        $subject = (new ReflectionClass(GameStrikeChat::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(GameStrikeChat::class, 'getMaimPayload');
        $method->setAccessible(true);

        /** @var array<string, mixed> $payload */
        $payload = $method->invoke($subject, 'Цель', $roll, 'Огонь');

        return $payload;
    }
}
