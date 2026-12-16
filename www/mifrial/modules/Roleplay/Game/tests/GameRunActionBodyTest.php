<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Service\GameRunActionBody;
use PHPUnit\Framework\TestCase;

/**
 * Разбор конверта game.runAction.
 */
final class GameRunActionBodyTest extends TestCase
{
    /**
     * Объявление удара разбирается в строки.
     *
     * @return void
     */
    public function testStrikeDeclareIsNormalized(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'strike',
            'code' => 'swing',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'strikes' => [[
                    'itemInventoryId' => 5,
                    'itemRuleCode' => 'sword',
                    'profileType' => 'strike',
                    'profileIndex' => 0,
                    'target' => ['type' => 'npc', 'id' => 2],
                ]],
                'chosenAmounts' => ['action-points' => 1],
            ],
        ]);

        self::assertSame('declare', $parsed['phase']);
        self::assertSame('strike', $parsed['kind']);
        self::assertSame('swing', $parsed['code']);
        self::assertSame(['type' => 'character', 'id' => 1], $parsed['actor']);
        self::assertCount(1, $parsed['context']['strikes']);
        self::assertSame(0, $parsed['context']['strikes'][0]['instanceIndex']);
        self::assertSame(['type' => 'npc', 'id' => 2], $parsed['context']['strikes'][0]['target']);
        self::assertSame(['action-points' => 1], $parsed['context']['chosenAmounts']);
    }

    /**
     * Ответ не требует кода и актора.
     *
     * @return void
     */
    public function testStrikeRespondHasNoCode(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'respond',
            'kind' => 'strike',
            'context' => ['defenses' => [[
                'reaction' => 'ignore',
                'expectedSheetVersion' => 3,
            ]]],
        ]);

        self::assertNull($parsed['code']);
        self::assertNull($parsed['actor']);
        self::assertNull($parsed['context']['defenses'][0]['target']);
    }

    /**
     * Объявление заклинания разбирается в контекст каста.
     *
     * @return void
     */
    public function testSpellDeclareIsNormalized(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'spell',
            'code' => 'lightning-strike',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 4,
                'pathCode' => 'arcanist',
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
                'usedPower' => [
                    'source' => ['kind' => 'characteristic', 'code' => 'magic-power'],
                    'value' => ['base' => 5, 'size' => 1],
                ],
                'target' => ['type' => 'npc', 'id' => 2],
                'expectedTargetVersion' => 7,
                'distanceIpari' => 3,
            ],
        ]);

        self::assertSame('spell', $parsed['kind']);
        self::assertSame('lightning-strike', $parsed['code']);
        self::assertSame(['type' => 'character', 'id' => 1], $parsed['actor']);
        self::assertSame('arcanist', $parsed['context']['pathCode']);
        self::assertSame(['type' => 'npc', 'id' => 2], $parsed['context']['target']);
        self::assertSame(7, $parsed['context']['expectedTargetVersion']);
        self::assertSame(3, $parsed['context']['distanceIpari']);
    }

    /**
     * Направление оси конуса в контексте площади нормализуется.
     *
     * @return void
     */
    public function testSpellAreaDirectionIsNormalized(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'check',
            'kind' => 'spell',
            'code' => 'flame-exhalation',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 4,
                'pathCode' => 'simple-magic',
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
                'usedPower' => [
                    'source' => ['kind' => 'characteristic', 'code' => 'magic-power'],
                    'value' => ['base' => 5, 'size' => 1],
                ],
                'targets' => [['type' => 'npc', 'id' => 2, 'expectedVersion' => 3]],
                'areaDirection' => 45,
            ],
        ]);

        self::assertSame(45, $parsed['context']['areaDirection']);
    }

    /**
     * Направление оси конуса вне 0..359 отклоняется.
     *
     * @return void
     */
    public function testSpellAreaDirectionOutOfRangeIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'check',
            'kind' => 'spell',
            'code' => 'flame-exhalation',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 4,
                'pathCode' => 'simple-magic',
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
                'usedPower' => [
                    'source' => ['kind' => 'characteristic', 'code' => 'magic-power'],
                    'value' => ['base' => 5, 'size' => 1],
                ],
                'targets' => [['type' => 'npc', 'id' => 2, 'expectedVersion' => 3]],
                'areaDirection' => 400,
            ],
        ]);
    }

    /**
     * Цель заклинания без версии листа отклоняется.
     *
     * @return void
     */
    public function testSpellTargetWithoutVersionIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'spell',
            'code' => 'lightning-strike',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 4,
                'pathCode' => 'arcanist',
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
                'usedPower' => [
                    'source' => ['kind' => 'characteristic', 'code' => 'magic-power'],
                    'value' => ['base' => 5, 'size' => 1],
                ],
                'target' => ['type' => 'npc', 'id' => 2],
            ],
        ]);
    }

    /**
     * Лишний ключ контекста заклинания отвергается.
     *
     * @return void
     */
    public function testUnknownSpellContextKeyIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'spell',
            'code' => 'lightning-strike',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 4,
                'pathCode' => 'arcanist',
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
                'usedPower' => [
                    'source' => ['kind' => 'characteristic', 'code' => 'magic-power'],
                    'value' => ['base' => 5, 'size' => 1],
                ],
                'damage' => 3,
            ],
        ]);
    }

    /**
     * Лишний ключ конверта отвергается.
     *
     * @return void
     */
    public function testUnknownEnvelopeKeyIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'action',
            'code' => 'wait',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 1,
                'followUpTargetKey' => null,
            ],
            'battleId' => 1,
        ]);
    }

    /**
     * Лишний ключ строки удара отвергается.
     *
     * @return void
     */
    public function testUnknownStrikeRowKeyIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'strike',
            'code' => 'swing',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => ['strikes' => [[
                'itemInventoryId' => 5,
                'itemRuleCode' => 'sword',
                'profileType' => 'strike',
                'profileIndex' => 0,
                'target' => ['type' => 'npc', 'id' => 2],
                'damage' => 3,
            ]]],
        ]);
    }

    /**
     * Неизвестный вид отвергается.
     *
     * @return void
     */
    public function testUnknownKindIsRejected(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'cast',
            'code' => 'wait',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'expectedSheetVersion' => 1,
                'followUpTargetKey' => null,
            ],
        ]);
    }

    /**
     * Рана принимает пару kind/id.
     *
     * @return void
     */
    public function testWoundIsNormalized(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'declare',
            'kind' => 'wound',
            'code' => 'squeeze',
            'actor' => ['type' => 'character', 'id' => 1],
            'context' => [
                'operation' => 'hold',
                'target' => ['kind' => 'npc', 'id' => 2],
                'stateId' => 7,
                'expectedSheetVersion' => 4,
            ],
        ]);

        self::assertSame('wound', $parsed['kind']);
        self::assertSame(['kind' => 'npc', 'id' => 2], $parsed['context']['target']);
        self::assertSame('hold', $parsed['context']['operation']);
    }

    /**
     * Прыжок цепи принимает размерную дистанцию.
     *
     * @return void
     */
    public function testChainTargetAcceptsDimensionalDistance(): void
    {
        $parsed = (new GameRunActionBody())->parse([
            'phase' => 'chain',
            'kind' => 'spell',
            'context' => [
                'castId' => 'cast-1',
                'chainTarget' => [
                    'type' => 'npc',
                    'id' => 2,
                    'distance' => [
                        'type' => 'ipari',
                        'value' => ['type' => 'literal', 'value' => ['base' => 3, 'size' => 1]],
                    ],
                ],
            ],
        ]);

        self::assertSame(6, $parsed['context']['chainTarget']['distanceIpari']);
    }

    /**
     * Старое целое и размерная дистанция не расходятся.
     *
     * @return void
     */
    public function testChainTargetRejectsDistanceMismatch(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'chain',
            'kind' => 'spell',
            'context' => [
                'castId' => 'cast-1',
                'chainTarget' => [
                    'type' => 'npc',
                    'id' => 2,
                    'distanceIpari' => 3,
                    'distance' => [
                        'type' => 'ipari',
                        'value' => ['type' => 'literal', 'value' => ['base' => 4, 'size' => 0]],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Дистанция в шагах у заклинания не поддерживается.
     *
     * @return void
     */
    public function testChainTargetRejectsStepDistance(): void
    {
        $this->expectException(ActionException::class);

        (new GameRunActionBody())->parse([
            'phase' => 'chain',
            'kind' => 'spell',
            'context' => [
                'castId' => 'cast-1',
                'chainTarget' => [
                    'type' => 'npc',
                    'id' => 2,
                    'distance' => [
                        'type' => 'step',
                        'value' => ['type' => 'literal', 'value' => ['base' => 1, 'size' => 0]],
                    ],
                ],
            ],
        ]);
    }
}
