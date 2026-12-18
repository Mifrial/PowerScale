<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Dto\ManifestStarting;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use PHPUnit\Framework\TestCase;

final class ManifestZoneTest extends TestCase
{
    /**
     * Кладбище и изгнание открыты по природе зоны даже без явного publicFace.
     *
     * @return void
     */
    public function testGraveyardAndExileArePublicFaceByKind(): void
    {
        self::assertTrue($this->zone(ZoneKind::GRAVEYARD)->hasPublicFace());
        self::assertTrue($this->zone(ZoneKind::EXILE)->hasPublicFace());
        self::assertFalse($this->zone(ZoneKind::HAND)->hasPublicFace());
        self::assertTrue($this->zone(ZoneKind::STORAGE, true)->hasPublicFace());
    }

    /**
     * Зона манифеста.
     *
     * @param ZoneKind $kind Вид.
     * @param bool $publicFace Явный флаг.
     *
     * @return ManifestZone Зона.
     */
    private function zone(ZoneKind $kind, bool $publicFace = false): ManifestZone
    {
        return new ManifestZone(
            'zone',
            'Зона',
            ZoneScope::SEAT,
            $kind,
            ZoneVisibility::PUBLIC,
            true,
            true,
            $publicFace,
            new ManifestStarting(StartingSource::NONE),
        );
    }
}
