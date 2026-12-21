<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Service\ThemeStateSanitizer;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use PHPUnit\Framework\TestCase;

final class ThemeStateSanitizerTest extends TestCase
{
    /**
     * Default: известная встроенная и своя пользовательская остаются.
     *
     * @return void
     */
    public function testDefaultRefKeepsKnownRefs(): void
    {
        $ownedRefs = ['user-12' => true];
        self::assertSame('fairy', ThemeStateSanitizer::sanitizeDefaultRef('fairy', $ownedRefs));
        self::assertSame('user-12', ThemeStateSanitizer::sanitizeDefaultRef('user-12', $ownedRefs));
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef(null, $ownedRefs));
    }

    /**
     * Default: неизвестная встроенная, чужая и битая ссылка отбрасываются.
     *
     * @return void
     */
    public function testDefaultRefDropsUnknownRefs(): void
    {
        $ownedRefs = ['user-12' => true];
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef('light', $ownedRefs));
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef('unknown-theme', $ownedRefs));
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef('user-13', $ownedRefs));
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef('user-0', $ownedRefs));
        self::assertNull(ThemeStateSanitizer::sanitizeDefaultRef('bad ref', $ownedRefs));
    }

    /**
     * Page: остаются только известные встроенные и свои пользовательские.
     *
     * @return void
     */
    public function testPageRecordsAreFilteredInOrder(): void
    {
        $records = [
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(1, 7, 'CardTable', 'fairy')),
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(2, 7, 'UserProfile', 'user-12')),
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(3, 7, 'Notes', 'unknown-theme')),
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(4, 7, 'Chat', 'user-13')),
            ThemePageRecord::fromNormalized(ThemeFixtures::pageRow(5, 7, 'Game', 'orkhan')),
        ];

        $filtered = ThemeStateSanitizer::sanitizePageRecords($records, ['user-12' => true]);

        self::assertSame(['CardTable', 'UserProfile', 'Game'], array_map(
            static fn (ThemePageRecord $record): string => $record->getPageKey(),
            $filtered,
        ));
    }
}
