<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Dto\CardTypeRef;
use Mifrial\Cards\Card\Dto\TableKind;
use Mifrial\Cards\CardTable\Dto\TableVersion;
use PHPUnit\Framework\TestCase;

final class CardDtosTest extends TestCase
{
    /**
     * Значения value-DTO контрактов.
     *
     * @return void
     */
    public function testValueDtosGetters(): void
    {
        $typeRef = new CardTypeRef('dki', 'wall');
        self::assertSame('dki', $typeRef->getRuleset());
        self::assertSame('wall', $typeRef->getType());

        $tableKind = new TableKind('dki', 'commander');
        self::assertSame('dki', $tableKind->getRuleset());
        self::assertSame('commander', $tableKind->getMode());

        $tableVersion = new TableVersion(7, 12);
        self::assertSame(7, $tableVersion->getTableId());
        self::assertSame(12, $tableVersion->getVersion());
    }
}
