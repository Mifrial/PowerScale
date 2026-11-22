<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackView;
use PHPUnit\Framework\TestCase;

/**
 * Вид пака отдаёт право записи даже без вариаций.
 */
final class BestiaryPackViewTest extends TestCase
{
    /**
     * Флаг canWrite лежит в секции pack и не зависит от вариаций.
     *
     * @return void
     */
    public function testCanWriteIsExposedForEmptyPack(): void
    {
        $pack = BestiaryPackRecord::fromNormalized([
            'id' => 1,
            'code' => 'bandits',
            'name' => 'Разбойники',
            'description' => '',
            'icon' => '',
            'scope' => 'personal',
            'owner_id' => 5,
            'active' => true,
            'sort_order' => 0,
        ]);

        $allowed = (new BestiaryPackView($pack, [], [], [], true))->toArray();
        $denied = (new BestiaryPackView($pack, [], [], [], false))->toArray();

        self::assertTrue($allowed['pack']['canWrite']);
        self::assertFalse($denied['pack']['canWrite']);
        self::assertSame([], $allowed['variations']);
    }
}
