<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameSceneFx;
use PHPUnit\Framework\TestCase;

/**
 * Заказ сцены: форма без координат, одна на ответ и вложение чата.
 */
final class GameSceneFxTest extends TestCase
{
    /**
     * Прыжок цепи отдаёт дугу с предыдущей целью.
     *
     * @return void
     */
    public function testBuildsChainHopPayload(): void
    {
        $payload = GameSceneFx::hopPayload($this->chain(), 'npc:6', 'npc:5', 'cast-1:hop:2');

        self::assertNotNull($payload);
        self::assertSame('hit', $payload['trigger']);
        self::assertSame('npc:9', $payload['casterKey']);
        self::assertSame('cast-1:hop:2', $payload['castKey']);
        self::assertSame(['npc:6'], $payload['targetKeys']);
        self::assertSame('npc:5', $payload['fromKey']);
        self::assertSame(
            [['effectId' => 'chain-arc', 'on' => 'hit', 'anchor' => 'target', 'scale' => null, 'delay' => null]],
            $payload['cues'],
        );
    }

    /**
     * Карточка без эффектов молчит.
     *
     * @return void
     */
    public function testSilentCardGivesNull(): void
    {
        $chain = $this->chain();
        $chain['vfx'] = [];

        self::assertNull(GameSceneFx::hopPayload($chain, 'npc:6', 'npc:5', 'cast-1:hop:1'));
    }

    /**
     * Битая строка эффекта не попадает в заказ.
     *
     * @return void
     */
    public function testSkipsMalformedCue(): void
    {
        $chain = $this->chain();
        $chain['vfx'] = [
            ['effectId' => '', 'on' => 'hit', 'anchor' => 'target'],
            ['effectId' => 'chain-arc', 'on' => 'сюда', 'anchor' => 'target'],
            ['effectId' => 'chain-arc', 'on' => 'hit', 'anchor' => 'target'],
        ];

        $payload = GameSceneFx::hopPayload($chain, 'npc:6', 'npc:5', 'cast-1:hop:1');

        self::assertNotNull($payload);
        self::assertCount(1, $payload['cues']);
    }

    /**
     * Состояние цепи с эффектом.
     *
     * @return array<string, mixed> Цепь.
     */
    private function chain(): array
    {
        return [
            'castId' => 'cast-1',
            'casterKey' => 'npc:9',
            'vfx' => [
                ['effectId' => 'chain-arc', 'on' => 'hit', 'anchor' => 'target', 'scale' => null, 'delay' => null],
            ],
        ];
    }
}
