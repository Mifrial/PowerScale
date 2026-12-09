<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Форма vfx: эффект сцены в спеке способности.
 */
final class SceneVfxSpecTest extends TestCase
{
    /**
     * Список эффектов разбирается в куски с точкой и событием.
     *
     * @return void
     */
    public function testCuesAreParsed(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            ['effect_id' => 'lightning-strike', 'on' => 'cast', 'anchor' => 'target', 'scale' => 1.5, 'delay' => 0.2],
            ['effect_id' => 'lightning-strike', 'on' => 'hit', 'anchor' => 'targets'],
        ]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        $vfx = $spec->getBase()->getVfx();
        self::assertCount(2, $vfx);
        self::assertSame('lightning-strike', $vfx[0]->getEffectId());
        self::assertSame('cast', $vfx[0]->getOn());
        self::assertSame('target', $vfx[0]->getAnchor());
        self::assertSame(1.5, $vfx[0]->getScale());
        self::assertSame(0.2, $vfx[0]->getDelay());
        self::assertNull($vfx[1]->getScale());
        self::assertNull($vfx[1]->getDelay());
    }

    /**
     * Пустой список — способность ничего не рисует.
     *
     * @return void
     */
    public function testEmptyListIsAllowed(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([]));

        self::assertFalse($read->isBroken(), (string) $read->getShapeKey());
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityWithBase::class, $spec);
        self::assertSame([], $spec->getBase()->getVfx());
    }

    /**
     * Неизвестная точка привязки ломает форму, а не молча играет не туда.
     *
     * @return void
     */
    public function testUnknownAnchorIsBroken(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            ['effect_id' => 'lightning-strike', 'on' => 'cast', 'anchor' => 'moon'],
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Без идентификатора эффекта строка бессмысленна.
     *
     * @return void
     */
    public function testMissingEffectIdIsBroken(): void
    {
        $read = RuleSpecs::read('ability', $this->skill([
            ['on' => 'cast', 'anchor' => 'target'],
        ]));

        self::assertTrue($read->isBroken());
    }

    /**
     * Минимальная карточка способности со списком эффектов.
     *
     * @param array<int, array<string, mixed>> $vfx Эффекты.
     *
     * @return array<string, mixed> Документ spec.
     */
    private function skill(array $vfx): array
    {
        return [
            'type' => 'skill',
            'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
            'grants' => [],
            'requirements' => [],
            'parent_ability_code' => null,
            'vfx' => $vfx,
        ];
    }
}
