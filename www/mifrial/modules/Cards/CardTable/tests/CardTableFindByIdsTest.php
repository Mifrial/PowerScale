<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Tests\Fixture\CountingOpenedRecords;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use PHPUnit\Framework\TestCase;

final class CardTableFindByIdsTest extends TestCase
{
    /**
     * Батч по >500 id делится на чанки, пустой список не читает таблицу, отсутствующие отбрасываются.
     *
     * @return void
     */
    public function testFindByIdsChunksEmptyAndMissing(): void
    {
        $instanceRows = [];
        for ($id = 1; $id <= 501; $id++) {
            $instanceRows[] = [
                'id' => $id,
                'zone_id' => 1,
                'definition_id' => null,
                'source_instance_id' => null,
                'owner_seat_id' => null,
                'controller_seat_id' => null,
                'face_up' => true,
                'rotated' => false,
                'is_token' => false,
                'position' => 0,
            ];
        }

        $instancesStore = new CountingOpenedRecords($instanceRows);
        $instances = new CardInstanceRepository($instancesStore);
        self::assertSame([], $instances->findByIds([]));
        self::assertSame(0, $instancesStore->getListCalls);
        $ids = range(1, 501);
        $found = $instances->findByIds(array_merge($ids, [1, 0, 99999]));
        self::assertCount(501, $found);
        self::assertArrayHasKey(501, $found);
        self::assertArrayNotHasKey(99999, $found);
        self::assertSame([500, 2], $instancesStore->getListLimits);

        $zonesStore = new CountingOpenedRecords([
            ['id' => 10, 'table_id' => 1, 'seat_id' => null, 'scope_key' => 'table', 'code' => 'stack', 'position' => 0],
        ]);
        $zones = new CardZoneRepository($zonesStore);
        self::assertSame([], $zones->findByIds([0, -1]));
        self::assertSame(0, $zonesStore->getListCalls);
        $zoneMap = $zones->findByIds([10, 99]);
        self::assertSame([10], array_keys($zoneMap));
    }

    /**
     * Битые строки в батче мапятся в CardInvalidException.
     *
     * @return void
     */
    public function testFindByIdsMapsBrokenRows(): void
    {
        $instances = new CardInstanceRepository(new InMemoryOpenedRecords([
            ['id' => 5, 'zone_id' => 'bad'],
        ]));
        try {
            $instances->findByIds([5]);
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }

        $zones = new CardZoneRepository(new InMemoryOpenedRecords([
            ['id' => 5, 'table_id' => 'bad'],
        ]));
        try {
            $zones->findByIds([5]);
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }
}
