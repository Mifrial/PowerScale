<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\DamageTypeSpec;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Группы типов урона в спеке damage_type.
 */
final class DamageTypeGroupsTest extends TestCase
{
    /**
     * Группы читаются, отсутствие ключа даёт пустой список.
     *
     * @return void
     */
    public function testGroupsAreParsed(): void
    {
        $with = RuleSpecs::read('damage_type', [
            'type' => 'damage_type',
            'forms' => ['genitive' => 'яда', 'dative' => 'яду'],
            'groups' => ['poison'],
        ]);
        $without = RuleSpecs::read('damage_type', [
            'type' => 'damage_type',
            'forms' => ['genitive' => 'огня', 'dative' => 'огню'],
        ]);

        self::assertFalse($with->isBroken());
        self::assertInstanceOf(DamageTypeSpec::class, $with->getSpec());
        self::assertSame(['poison'], $with->getSpec()->getGroups());
        self::assertFalse($without->isBroken());
        self::assertInstanceOf(DamageTypeSpec::class, $without->getSpec());
        self::assertSame([], $without->getSpec()->getGroups());
    }
}
