<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Tests\Fixture\CountingOpenedRecords;
use Mifrial\Cards\CardTable\Dto\CardTableDeliveryRecord;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryProjector;
use Mifrial\Cards\CardTable\Service\CardTablePrivacy;
use PHPUnit\Framework\TestCase;

final class CardTableDeliveryProjectorTest extends TestCase
{
    /**
     * Скрытая карта чужой руки сворачивается в seat, своя/публичная остаётся card,
     * удалённая карта отбрасывается, контейнерные ключи сохраняются; батч без N+1.
     *
     * @return void
     */
    public function testProjectsHiddenCardsAndBatchesByIds(): void
    {
        $zones = new CountingOpenedRecords([
            ['id' => 10, 'table_id' => 1, 'seat_id' => 1, 'scope_key' => 'seat:1', 'code' => 'hand', 'position' => 0],
            ['id' => 11, 'table_id' => 1, 'seat_id' => 2, 'scope_key' => 'seat:2', 'code' => 'hand', 'position' => 0],
            ['id' => 12, 'table_id' => 1, 'seat_id' => null, 'scope_key' => 'table', 'code' => 'stack', 'position' => 1],
        ]);
        $instances = new CountingOpenedRecords([
            $this->cardRow(1, 10, true),
            $this->cardRow(2, 11, false),
            $this->cardRow(3, 12, true),
        ]);
        $projector = new CardTableDeliveryProjector(
            new CardInstanceRepository($instances),
            new CardZoneRepository($zones),
            new CardTablePrivacy(),
            new CardTableDeliveryKeys(),
        );
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $mode = null;
        foreach ($manifest->getModes() as $entry) {
            if ($entry->getCode() === 'commander') {
                $mode = $entry;
            }
        }

        $rows = [
            CardTableDeliveryRecord::fromNormalized([
                'id' => 1,
                'table_id' => 1,
                'version' => 2,
                'keys' => [['type' => 'table', 'id' => 1]],
            ]),
            CardTableDeliveryRecord::fromNormalized([
                'id' => 2,
                'table_id' => 1,
                'version' => 3,
                'keys' => [
                    ['type' => 'card', 'id' => 1],
                    ['type' => 'card', 'id' => 2],
                    ['type' => 'card', 'id' => 3],
                    ['type' => 'card', 'id' => 99],
                    ['type' => 'zone', 'id' => 12],
                ],
            ]),
        ];
        $keys = $projector->project($rows, $mode, 1);
        self::assertSame([
            ['type' => 'card', 'id' => 1],
            ['type' => 'card', 'id' => 3],
            ['type' => 'seat', 'id' => 2],
            ['type' => 'table', 'id' => 1],
            ['type' => 'zone', 'id' => 12],
        ], $keys);
        self::assertSame(1, $instances->getListCalls);
        self::assertSame(1, $zones->getListCalls);

        // Для стула 2 своя рука открыта, чужая рука стула 1 скрыта.
        $actor2Keys = $projector->project($rows, $mode, 2);
        self::assertSame([
            ['type' => 'card', 'id' => 2],
            ['type' => 'card', 'id' => 3],
            ['type' => 'seat', 'id' => 1],
            ['type' => 'table', 'id' => 1],
            ['type' => 'zone', 'id' => 12],
        ], $actor2Keys);
    }

    /**
     * Скрытая чужая публичная по видимости рубашка в приватной зоне не раскрывает card.
     *
     * @return void
     */
    public function testPrivateZoneCardCollapsesToOwnerSeat(): void
    {
        $zones = new InMemoryOpenedRecords([
            ['id' => 10, 'table_id' => 1, 'seat_id' => 2, 'scope_key' => 'seat:2', 'code' => 'deck', 'position' => 0],
        ]);
        $instances = new InMemoryOpenedRecords([$this->cardRow(5, 10, false)]);
        $projector = new CardTableDeliveryProjector(
            new CardInstanceRepository($instances),
            new CardZoneRepository($zones),
        );
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $mode = $manifest->getModes()[0];
        $keys = $projector->project(
            [CardTableDeliveryRecord::fromNormalized([
                'id' => 1,
                'table_id' => 1,
                'version' => 2,
                'keys' => [['type' => 'card', 'id' => 5], ['type' => 'zone', 'id' => 10]],
            ])],
            $mode,
            1,
        );
        self::assertSame([
            ['type' => 'seat', 'id' => 2],
            ['type' => 'zone', 'id' => 10],
        ], $keys);
    }

    /**
     * Хот-сит проекция: кадр под активным стулом 1 скрывает карту стула 2 в seat-ключ,
     * под активным стулом 2 отдаёт card-ключ.
     *
     * @return void
     */
    public function testHotSeatFramePrivacySwitchesByActiveSeat(): void
    {
        $zones = new InMemoryOpenedRecords([
            ['id' => 10, 'table_id' => 1, 'seat_id' => 1, 'scope_key' => 'seat:1', 'code' => 'hand', 'position' => 0],
            ['id' => 11, 'table_id' => 1, 'seat_id' => 2, 'scope_key' => 'seat:2', 'code' => 'hand', 'position' => 0],
        ]);
        $instances = new InMemoryOpenedRecords([
            $this->cardRow(1, 10, false),
            $this->cardRow(2, 11, false),
        ]);
        $projector = new CardTableDeliveryProjector(
            new CardInstanceRepository($instances),
            new CardZoneRepository($zones),
        );
        $manifest = (new RuleSetManifestValidator())->validateManifest(DkiManifest::data());
        $mode = $manifest->getModes()[0];
        $rows = [
            CardTableDeliveryRecord::fromNormalized([
                'id' => 1,
                'table_id' => 1,
                'version' => 2,
                'keys' => [['type' => 'card', 'id' => 1], ['type' => 'card', 'id' => 2]],
            ]),
        ];
        $seatOne = $projector->project($rows, $mode, 1);
        self::assertSame([
            ['type' => 'card', 'id' => 1],
            ['type' => 'seat', 'id' => 2],
        ], $seatOne);
        self::assertNotContains(['type' => 'card', 'id' => 2], $seatOne);
        $seatTwo = $projector->project($rows, $mode, 2);
        self::assertSame([
            ['type' => 'card', 'id' => 2],
            ['type' => 'seat', 'id' => 1],
        ], $seatTwo);
    }

    /**
     * Строка экземпляра.
     *
     * @param int $id Id.
     * @param int $zoneId Зона.
     * @param bool $faceUp Лицом вверх.
     *
     * @return array<string, mixed> Строка.
     */
    private function cardRow(int $id, int $zoneId, bool $faceUp): array
    {
        return [
            'id' => $id,
            'zone_id' => $zoneId,
            'definition_id' => null,
            'source_instance_id' => null,
            'owner_seat_id' => null,
            'controller_seat_id' => null,
            'face_up' => $faceUp,
            'rotated' => false,
            'is_token' => false,
            'position' => 0,
        ];
    }
}
