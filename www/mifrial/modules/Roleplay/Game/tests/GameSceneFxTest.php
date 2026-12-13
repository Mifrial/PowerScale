<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameSceneFx;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SceneVfxCue;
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
     * Попадание берёт только эффекты `on: hit`.
     *
     * @return void
     */
    public function testBuildsHitPayloadOnlyFromHitCues(): void
    {
        $cues = [
            new SceneVfxCue('lightning-strike', 'cast', 'target', null, null),
            new SceneVfxCue('electrified', 'hit', 'target', null, null),
        ];

        $payload = GameSceneFx::hitPayloadOf($cues, 'character:1', 'spell-9:hit', 'npc:2');

        self::assertNotNull($payload);
        self::assertSame('hit', $payload['trigger']);
        self::assertSame('character:1', $payload['casterKey']);
        self::assertSame('spell-9:hit', $payload['castKey']);
        self::assertSame(['npc:2'], $payload['targetKeys']);
        self::assertSame(
            [['effectId' => 'electrified', 'on' => 'hit', 'anchor' => 'target', 'scale' => null, 'delay' => null]],
            $payload['cues'],
        );
    }

    /**
     * Без эффектов попадания заказа нет.
     *
     * @return void
     */
    public function testHitPayloadWithoutHitCuesIsSilent(): void
    {
        self::assertNull(GameSceneFx::hitPayloadOf(
            [new SceneVfxCue('lightning-strike', 'cast', 'target', null, null)],
            'character:1',
            'spell-9:hit',
            'npc:2',
        ));
    }

    /**
     * Взрыв отклонения отдаёт волну с радиусом и своими ключами.
     *
     * @return void
     */
    public function testBuildsBurstPayload(): void
    {
        $cues = [
            new SceneVfxCue('magic-wave', 'burst', 'caster', null, null),
            new SceneVfxCue('lightning-strike', 'cast', 'target', null, null),
        ];

        $payload = GameSceneFx::burstPayload($cues, 'character:1', 'cast-1', 192, ['character:1', 'npc:2']);

        self::assertNotNull($payload);
        self::assertSame('burst', $payload['trigger']);
        self::assertSame('character:1', $payload['casterKey']);
        self::assertSame('cast-1:burst', $payload['castKey']);
        self::assertSame(192, $payload['radius']);
        self::assertSame(['character:1', 'npc:2'], $payload['targetKeys']);
        self::assertCount(1, $payload['cues']);
        self::assertSame('magic-wave', $payload['cues'][0]['effectId']);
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
