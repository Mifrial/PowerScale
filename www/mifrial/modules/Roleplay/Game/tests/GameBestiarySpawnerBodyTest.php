<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameBestiarySpawner;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Тело команды спавна: variationId добавляется только при ненулевом значении.
 */
final class GameBestiarySpawnerBodyTest extends TestCase
{
    /**
     * Старое тело B3 не меняется при спавне без вариации.
     *
     * @return void
     */
    public function testBodyWithoutVariation(): void
    {
        self::assertSame(
            [
                'creatureId' => 7,
                'count' => 3,
                'names' => ['A'],
                'visibility' => ['scope' => 'all'],
                'sessionId' => null,
            ],
            $this->body(7, 3, ['A'], ['scope' => 'all'], null, null),
        );
    }

    /**
     * Вариация добавляет ключ, сохраняя различие тел для replay.
     *
     * @return void
     */
    public function testBodyWithVariation(): void
    {
        $body = $this->body(7, 3, ['A'], ['scope' => 'all'], null, 12);

        self::assertSame(12, $body['variationId']);
        self::assertCount(6, $body);
    }

    /**
     * Подтверждение потери добавляет ключ, старые тела остаются прежними.
     *
     * @return void
     */
    public function testBodyWithAcknowledgedLoss(): void
    {
        $body = $this->body(7, 3, ['A'], ['scope' => 'all'], null, 12, true);

        self::assertTrue($body['acknowledgeLoss']);
        self::assertCount(7, $body);
        self::assertArrayNotHasKey('acknowledgeLoss', $this->body(7, 3, ['A'], ['scope' => 'all'], null, 12));
    }

    /**
     * Вызывает приватный сборщик тела без конструктора спавнера.
     *
     * @param int $creatureId Существо.
     * @param int $count Число.
     * @param array<int, string> $names Имена.
     * @param array<string, mixed> $visibility Видимость.
     * @param int|null $sessionId Сессия.
     * @param int|null $variationId Вариация.
     * @param bool $acknowledgeLoss Подтверждение потери элементов.
     *
     * @return array<string, mixed> Тело.
     */
    private function body(
        int $creatureId,
        int $count,
        array $names,
        array $visibility,
        ?int $sessionId,
        ?int $variationId,
        bool $acknowledgeLoss = false,
    ): array {
        $reflection = new ReflectionClass(GameBestiarySpawner::class);
        $spawner = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('body');

        /** @var array<string, mixed> $result */
        $result = $method->invoke(
            $spawner,
            $creatureId,
            $count,
            $names,
            $visibility,
            $sessionId,
            $variationId,
            $acknowledgeLoss,
        );

        return $result;
    }
}
