<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackCreatureRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use PHPUnit\Framework\TestCase;

/**
 * Подписи в JSON вида пака: имя пространства и имя существа.
 */
final class BestiaryPackViewDtoTest extends TestCase
{
    /**
     * Живое имя мира не затирает снимок кода.
     *
     * @return void
     */
    public function testVariationKeepsSpaceCodeSnapshot(): void
    {
        $variation = BestiaryPackVariationRecord::fromNormalized([
            'id' => 10,
            'pack_id' => 1,
            'pack_code' => 'bandits',
            'pack_name' => 'Разбойники',
            'pack_scope' => 'shared',
            'pack_active' => true,
            'space_id' => 3,
            'space_code' => 'actual',
            'space_name' => 'Актуальные правила',
            'revision' => 79,
            'source_variation_id' => null,
            'active' => true,
            'can_write' => true,
        ]);

        self::assertSame('Актуальные правила', $variation->toArray()['spaceName']);
        self::assertSame('actual', $variation->withSpaceName('Другое имя')->getSpaceCode());
        self::assertSame('Другое имя', $variation->withSpaceName('Другое имя')->getSpaceName());
    }

    /**
     * Имя существа — подпись вхождения, id остаётся ключом.
     *
     * @return void
     */
    public function testCreatureEntryHasDisplayName(): void
    {
        $entry = BestiaryPackCreatureRecord::fromNormalized([
            'id' => 1,
            'variation_id' => 10,
            'creature_id' => 2,
            'section_code' => 'rank-and-file',
            'sort_order' => 0,
        ])->withCreatureName('Волк-мутант');

        self::assertSame(2, $entry->getCreatureId());
        self::assertSame('Волк-мутант', $entry->toArray()['creatureName']);
    }
}
