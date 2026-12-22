<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardTable\Dto\CardCounterRecord;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardLinkRecord;
use Mifrial\Cards\CardTable\Dto\CardOverrideRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
use Mifrial\Cards\CardTable\Service\CardTableRules;
use Mifrial\Cards\CardTable\Service\CardTableViewAssembler;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;

final class CardTableViewAssemblerTest extends TestCase
{
    /**
     * Два актора на одном столе: чужая рука — только количество, рубашки без определения,
     * findViews вызывается только для видимых определений.
     *
     * @return void
     */
    public function testPrivacyForTwoActorsAndRequestedDefinitions(): void
    {
        $manifest = $this->manifestRecord(DkiManifest::data());
        $snapshot = $this->runningSnapshot($manifest);
        $requested = [];
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->method('findViews')->willReturnCallback(function (array $ids, bool $includeInactive) use (&$requested): array {
            self::assertTrue($includeInactive);
            $requested[] = $ids;
            $result = [];
            foreach ($ids as $id) {
                $result[$id] = ['id' => $id, 'name' => 'Def ' . $id];
            }

            return $result;
        });
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));

        $viewOne = $assembler->assemble($snapshot, new RequestActor(1, [], false));
        self::assertSame(
            ['table', 'manifest', 'seats', 'setup', 'mySeatId', 'access', 'zones', 'links', 'offers'],
            array_keys($viewOne),
        );
        self::assertSame(
            ['id', 'hostId', 'ruleset', 'mode', 'hotSeat', 'name', 'status', 'version', 'chatId', 'turnSeatId', 'round', 'phase', 'createdAt', 'updatedAt', 'counters'],
            array_keys($viewOne['table']),
        );
        self::assertSame('host', $viewOne['access']);
        self::assertSame(1, $viewOne['mySeatId']);
        self::assertNull($viewOne['setup']);
        self::assertSame(1, $viewOne['seats'][0]['handCount']);
        self::assertSame(1, $viewOne['seats'][1]['handCount']);
        self::assertSame(
            ['id', 'position', 'turnOrder', 'userId', 'reservedUserId', 'deckId', 'isHost', 'handCount', 'counters'],
            array_keys($viewOne['seats'][0]),
        );
        self::assertSame(
            ['id', 'seatId', 'code', 'title', 'scope', 'kind', 'visibility', 'ownerOnly', 'active', 'publicFace', 'position', 'count', 'hidden', 'counters', 'cards'],
            array_keys($viewOne['zones'][0]),
        );
        $zoneByKey = [];
        foreach ($viewOne['zones'] as $zone) {
            $zoneByKey[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertTrue($zoneByKey['2|hand']['hidden']);
        self::assertSame([], $zoneByKey['2|hand']['cards']);
        self::assertSame(1, $zoneByKey['2|hand']['count']);
        $ownHandCard = $zoneByKey['1|hand']['cards'][0];
        self::assertFalse($ownHandCard['hidden']);
        self::assertSame(1, $ownHandCard['definitionId']);
        self::assertSame(['id' => 1, 'name' => 'Def 1'], $ownHandCard['definition']);
        self::assertSame(
            ['id', 'zoneId', 'position', 'faceUp', 'rotated', 'isToken', 'ownerSeatId', 'controllerSeatId', 'hidden', 'sourceInstanceId', 'definitionId', 'definition', 'counters', 'overrides'],
            array_keys($ownHandCard),
        );
        $stackCards = [];
        foreach ($zoneByKey['table|stack']['cards'] as $card) {
            $stackCards[$card['id']] = $card;
        }
        self::assertTrue($stackCards[3]['hidden']);
        self::assertNull($stackCards[3]['definitionId']);
        self::assertNull($stackCards[3]['definition']);
        self::assertNull($stackCards[3]['sourceInstanceId']);
        self::assertTrue($stackCards[4]['hidden']);
        self::assertFalse($stackCards[5]['hidden']);
        self::assertSame(5, $stackCards[5]['definitionId']);
        // Публичная открытая карта чужого стула видна и запрошена, скрытая рубашка — нет.
        self::assertFalse($zoneByKey['2|graveyard']['cards'][0]['hidden']);
        self::assertSame(1, $zoneByKey['2|graveyard']['cards'][0]['definitionId']);
        // Кладбище помечено publicFace: лежащая лицом вниз карта всё равно видна всем.
        $graveCards = [];
        foreach ($zoneByKey['2|graveyard']['cards'] as $card) {
            $graveCards[$card['id']] = $card;
        }
        self::assertFalse($graveCards[8]['faceUp']);
        self::assertFalse($graveCards[8]['hidden']);
        self::assertSame(1, $graveCards[8]['definitionId']);
        self::assertSame(1, count($requested));
        $ids = $requested[0];
        sort($ids);
        self::assertSame([1, 2, 5], $ids);

        $viewTwo = $assembler->assemble($this->runningSnapshot($manifest, 'seat'), new RequestActor(2, [], false));
        self::assertSame('seat', $viewTwo['access']);
        self::assertSame(2, $viewTwo['mySeatId']);
        foreach ($viewTwo['zones'] as $zone) {
            if ($zone['seatId'] === 1 && $zone['code'] === 'hand') {
                self::assertTrue($zone['hidden']);
                self::assertSame([], $zone['cards']);
            }
        }
        $twoStack = [];
        foreach ($viewTwo['zones'] as $zone) {
            if ($zone['seatId'] === null && $zone['code'] === 'stack') {
                foreach ($zone['cards'] as $card) {
                    $twoStack[$card['id']] = $card;
                }
            }
        }
        self::assertFalse($twoStack[4]['hidden']);
        self::assertSame(4, $twoStack[4]['definitionId']);
        self::assertTrue($twoStack[3]['hidden']);
    }

    /**
     * Подготовительный setup: приватные выборы чужого стула скрыты; open — setup null.
     *
     * @return void
     */
    public function testPreparingSetupPrivacyAndOpenProjection(): void
    {
        $data = DkiManifest::data();
        foreach ($data['modes'][0]['zones'] as &$zone) {
            if (($zone['code'] ?? null) === 'hero') {
                $zone['visibility'] = 'private';
            }
        }
        unset($zone);
        $manifest = $this->manifestRecord($data);
        $choices = [
            $this->choice(1, 1, 'hero', 1),
            $this->choice(2, 2, 'hero', 2),
            TableSetupChoiceRecord::fromNormalized([
                'id' => 3,
                'table_id' => 1,
                'seat_id' => null,
                'scope_key' => 'table',
                'zone_code' => 'nonexistent',
                'definition_id' => 1,
                'position' => 0,
            ]),
        ];
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->expects(self::never())->method('findViews');
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));
        $preparing = $this->snapshot($manifest, 'preparing', 'host', [], $choices);
        $view = $assembler->assemble($preparing, new RequestActor(1, [], false));
        self::assertNotNull($view['setup']);
        self::assertSame([], $view['zones']);
        $seatSetups = $view['setup']['seats'];
        self::assertSame([1], $seatSetups[0]['zones'][0]['definitionIds']);
        self::assertSame([], $seatSetups[1]['zones']);
        self::assertSame([], $view['setup']['tableZones']);

        $open = $this->snapshot($manifest, 'preparing', 'open', [], $choices);
        $openView = $assembler->assemble($open, new RequestActor(9, [], false));
        self::assertSame('open', $openView['access']);
        self::assertNull($openView['mySeatId']);
        self::assertNull($openView['setup']);
        self::assertSame([], $openView['zones']);
        self::assertStringNotContainsString('"hero"', json_encode($openView['setup']) ?: '');
    }

    /**
     * Завершённый стол сохраняет приватность.
     *
     * @return void
     */
    public function testFinishedKeepsPrivacy(): void
    {
        $manifest = $this->manifestRecord(DkiManifest::data());
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->method('findViews')->willReturnCallback(static function (array $ids): array {
            $result = [];
            foreach ($ids as $id) {
                $result[$id] = ['id' => $id];
            }

            return $result;
        });
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));
        $snapshot = $this->snapshot($manifest, 'finished', 'host', $this->runningZones(), $this->runningInstances());
        $view = $assembler->assemble($snapshot, new RequestActor(1, [], false));
        self::assertNull($view['setup']);
        foreach ($view['zones'] as $zone) {
            if ($zone['seatId'] === 2 && $zone['code'] === 'hand') {
                self::assertTrue($zone['hidden']);
                self::assertSame([], $zone['cards']);
            }
        }
    }

    /**
     * Счётчики, оверрайды и связи фильтруются под двух акторов, включая контроллера рубашки.
     *
     * @return void
     */
    public function testToolsProjectionPrivacyAndSorting(): void
    {
        $manifest = $this->manifestRecord(DkiManifest::data());
        $requested = [];
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->method('findViews')->willReturnCallback(function (array $ids, bool $_includeInactive) use (&$requested): array {
            $requested[] = $ids;
            $result = [];
            foreach ($ids as $id) {
                $result[$id] = ['id' => $id, 'name' => 'Def ' . $id];
            }

            return $result;
        });
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));
        $counters = [
            $this->counter(1, 1, 'table', 1, 'hp', 20),
            $this->counter(2, 1, 'seat', 1, 'mana', 3),
            $this->counter(3, 1, 'zone', 10, 'shield', 2),
            $this->counter(4, 1, 'zone', 11, 'mana', 4),
            $this->counter(5, 1, 'card', 5, 'reaction', 1),
            $this->counter(6, 1, 'card', 4, 'bond', 2),
            $this->counter(7, 1, 'card', 3, 'poison', 5),
        ];
        $overrides = [
            $this->override(1, 5, 'wall', 3, 'turn'),
            $this->override(2, 4, 'attack', 7, 'round'),
            $this->override(3, 3, 'attack', 9, 'turn'),
        ];
        $links = [
            $this->link(1, 4, 5, 'attach', 0),
            $this->link(2, 5, 6, 'embed', 0),
            $this->link(3, 5, 3, 'attach', 0),
            $this->link(4, 1, 5, 'attach', 0),
        ];
        $snapshot = $this->snapshot(
            $manifest,
            'running',
            'host',
            $this->runningZones(),
            $this->runningInstances(),
            $counters,
            $overrides,
            $links,
        );
        $viewHost = $assembler->assemble($snapshot, new RequestActor(1, [], false));
        self::assertSame([['type' => 'hp', 'count' => 20]], $viewHost['table']['counters']);
        self::assertSame([['type' => 'mana', 'count' => 3]], $viewHost['seats'][0]['counters']);
        self::assertSame([], $viewHost['seats'][1]['counters']);
        $hostZones = [];
        foreach ($viewHost['zones'] as $zone) {
            $hostZones[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertSame([['type' => 'shield', 'count' => 2]], $hostZones['1|hand']['counters']);
        self::assertSame([], $hostZones['2|hand']['counters']);
        self::assertSame([], $hostZones['2|hand']['cards']);
        $hostStack = [];
        foreach ($hostZones['table|stack']['cards'] as $card) {
            $hostStack[$card['id']] = $card;
        }
        self::assertSame([['type' => 'reaction', 'count' => 1]], $hostStack[5]['counters']);
        self::assertSame(
            [['field' => 'wall', 'value' => 3, 'until' => 'turn']],
            $hostStack[5]['overrides'],
        );
        self::assertSame([], $hostStack[4]['counters']);
        self::assertSame([], $hostStack[4]['overrides']);
        self::assertSame([], $hostStack[3]['counters']);
        self::assertSame([], $hostStack[3]['overrides']);
        self::assertSame([4, 2], array_column($viewHost['links'], 'id'));
        self::assertNotContains(3, array_column($viewHost['links'], 'childInstanceId'));
        $hostRequested = $requested[0] ?? [];
        sort($hostRequested);
        self::assertNotContains(4, $hostRequested);
        self::assertNotContains(3, $hostRequested);

        $viewSeat = $assembler->assemble($this->snapshot(
            $manifest,
            'running',
            'seat',
            $this->runningZones(),
            $this->runningInstances(),
            $counters,
            $overrides,
            $links,
        ), new RequestActor(2, [], false));
        self::assertSame([['type' => 'hp', 'count' => 20]], $viewSeat['table']['counters']);
        self::assertSame([['type' => 'mana', 'count' => 3]], $viewSeat['seats'][0]['counters']);
        $seatZones = [];
        foreach ($viewSeat['zones'] as $zone) {
            $seatZones[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertSame([], $seatZones['1|hand']['counters']);
        self::assertSame([], $seatZones['1|hand']['cards']);
        self::assertSame([['type' => 'mana', 'count' => 4]], $seatZones['2|hand']['counters']);
        $seatStack = [];
        foreach ($seatZones['table|stack']['cards'] as $card) {
            $seatStack[$card['id']] = $card;
        }
        self::assertSame([['type' => 'bond', 'count' => 2]], $seatStack[4]['counters']);
        self::assertSame(
            [['field' => 'attack', 'value' => 7, 'until' => 'round']],
            $seatStack[4]['overrides'],
        );
        self::assertSame([], $seatStack[3]['overrides']);
        self::assertSame([1, 2], array_column($viewSeat['links'], 'id'));
        $seatRequested = $requested[1] ?? [];
        self::assertContains(4, $seatRequested);
        self::assertNotContains(3, $seatRequested);

        $prepared = $this->snapshot(
            $manifest,
            'preparing',
            'host',
            $this->runningZones(),
            $this->runningInstances(),
            $counters,
            $overrides,
            $links,
        );
        $preparingView = $assembler->assemble($prepared, new RequestActor(1, [], false));
        self::assertSame([], $preparingView['table']['counters']);
        foreach ($preparingView['seats'] as $seat) {
            self::assertSame([], $seat['counters']);
        }
        self::assertSame([], $preparingView['zones']);
        self::assertSame([], $preparingView['links']);
    }

    /**
     * Хот-сит: проекция стульев хостом, активный стул задаёт mySeatId и приватность рук.
     *
     * @return void
     */
    public function testHotSeatProjectionSeatOwnershipAndPrivacySwitch(): void
    {
        $manifest = $this->manifestRecord(DkiManifest::data());
        $requested = [];
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->method('findViews')->willReturnCallback(function (array $ids) use (&$requested): array {
            $requested[] = $ids;
            $result = [];
            foreach ($ids as $id) {
                $result[$id] = ['id' => $id, 'name' => 'Def ' . $id];
            }

            return $result;
        });
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));
        $zones = $this->hotSeatZones();
        $instances = $this->hotSeatInstances();

        $seatOne = $assembler->assemble(
            $this->hotSeatSnapshot($manifest, 'running', 1, $zones, $instances),
            new RequestActor(1, [], false),
        );
        self::assertTrue($seatOne['table']['hotSeat']);
        self::assertSame(1, $seatOne['mySeatId']);
        self::assertSame('host', $seatOne['access']);
        foreach ($seatOne['seats'] as $index => $seat) {
            self::assertSame(1, $seat['userId']);
            self::assertNull($seat['reservedUserId']);
            self::assertSame($index === 0, $seat['isHost']);
        }
        $zonesOne = [];
        foreach ($seatOne['zones'] as $zone) {
            $zonesOne[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertFalse($zonesOne['1|hand']['hidden']);
        self::assertSame(1, $zonesOne['1|hand']['cards'][0]['definitionId']);
        self::assertTrue($zonesOne['2|hand']['hidden']);
        self::assertSame([], $zonesOne['2|hand']['cards']);
        self::assertSame(1, $zonesOne['2|hand']['count']);
        self::assertStringNotContainsString('Def 2', json_encode($seatOne) ?: '');
        $requestedOne = $requested[0] ?? [];
        sort($requestedOne);
        self::assertSame([1, 5], $requestedOne);

        $seatTwo = $assembler->assemble(
            $this->hotSeatSnapshot($manifest, 'running', 2, $zones, $instances),
            new RequestActor(1, [], false),
        );
        self::assertSame(2, $seatTwo['mySeatId']);
        self::assertSame(1, $seatTwo['table']['hostId']);
        $zonesTwo = [];
        foreach ($seatTwo['zones'] as $zone) {
            $zonesTwo[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertTrue($zonesTwo['1|hand']['hidden']);
        self::assertSame([], $zonesTwo['1|hand']['cards']);
        self::assertFalse($zonesTwo['2|hand']['hidden']);
        self::assertSame(2, $zonesTwo['2|hand']['cards'][0]['definitionId']);
        self::assertSame(['id' => 2, 'name' => 'Def 2'], $zonesTwo['2|hand']['cards'][0]['definition']);
        $requestedTwo = $requested[1] ?? [];
        sort($requestedTwo);
        self::assertSame([2, 5], $requestedTwo);
    }

    /**
     * Хот-сит подготовка: приватные выборы setup видны только активному стулу.
     *
     * @return void
     */
    public function testHotSeatPreparingSetupPrivacyByActiveSeat(): void
    {
        $data = DkiManifest::data();
        foreach ($data['modes'][0]['zones'] as &$zone) {
            if (($zone['code'] ?? null) === 'hero') {
                $zone['visibility'] = 'private';
            }
        }
        unset($zone);
        $manifest = $this->manifestRecord($data);
        $views = $this->createMock(ICardDefinitionViews::class);
        $views->expects(self::never())->method('findViews');
        $assembler = new CardTableViewAssembler($views, $this->rules($manifest));
        $choices = [
            $this->choice(1, 1, 'hero', 1),
            $this->choice(2, 2, 'hero', 2),
            $this->choice(3, 3, 'hero', 5),
        ];
        $seatOne = $assembler->assemble(
            $this->hotSeatSnapshot($manifest, 'preparing', 1, [], $choices),
            new RequestActor(1, [], false),
        );
        self::assertSame([1], $seatOne['setup']['seats'][0]['zones'][0]['definitionIds']);
        self::assertSame([], $seatOne['setup']['seats'][1]['zones']);
        self::assertSame([], $seatOne['setup']['seats'][2]['zones']);

        $seatTwo = $assembler->assemble(
            $this->hotSeatSnapshot($manifest, 'preparing', 2, [], $choices),
            new RequestActor(1, [], false),
        );
        self::assertSame([], $seatTwo['setup']['seats'][0]['zones']);
        self::assertSame([2], $seatTwo['setup']['seats'][1]['zones'][0]['definitionIds']);
        self::assertSame([], $seatTwo['setup']['seats'][2]['zones']);
    }

    /**
     * Снимок хот-сит-стола на 3 стула с выбранным активным стулом.
     *
     * @param RuleSetRecord $manifest Манифест.
     * @param string $status Статус.
     * @param int $activeSeatId Активный стул.
     * @param array<int, CardZoneRecord> $zones Зоны.
     * @param array<int, CardInstanceRecord>|array<int, TableSetupChoiceRecord> $rows Экземпляры/выборы.
     *
     * @return CardTableSnapshot Снимок.
     */
    private function hotSeatSnapshot(
        RuleSetRecord $manifest,
        string $status,
        int $activeSeatId,
        array $zones,
        array $rows,
    ): CardTableSnapshot {
        $table = CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Хот-сит',
            'status' => $status,
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => 1,
            'round' => 0,
            'phase' => '',
            'hot_seat' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(2),
        ]);
        $seats = [
            CardTableSeatRecord::fromNormalized([
                'id' => 1, 'table_id' => 1, 'user_id' => 1, 'reserved_user_id' => null,
                'position' => 1, 'deck_id' => 1,
            ]),
            CardTableSeatRecord::fromNormalized([
                'id' => 2, 'table_id' => 1, 'user_id' => null, 'reserved_user_id' => null,
                'position' => 2, 'deck_id' => 1,
            ]),
            CardTableSeatRecord::fromNormalized([
                'id' => 3, 'table_id' => 1, 'user_id' => null, 'reserved_user_id' => null,
                'position' => 3, 'deck_id' => 1,
            ]),
        ];
        $choices = [];
        $instances = [];
        foreach ($rows as $row) {
            if ($row instanceof TableSetupChoiceRecord) {
                $choices[] = $row;
            } else {
                $instances[] = $row;
            }
        }

        return new CardTableSnapshot(
            $table,
            $seats,
            $choices,
            $zones,
            $instances,
            $manifest,
            'host',
            [],
            [],
            [],
            $activeSeatId,
        );
    }

    /**
     * Зоны хот-сит-стола: две руки, приватная зона стула 2 и общий стек.
     *
     * @return array<int, CardZoneRecord> Зоны.
     */
    private function hotSeatZones(): array
    {
        $rows = [
            [10, 1, 'hand'],
            [11, 2, 'hand'],
            [12, null, 'stack'],
            [13, 2, 'talents'],
        ];
        $zones = [];
        foreach ($rows as [$id, $seatId, $code]) {
            $zones[] = CardZoneRecord::fromNormalized([
                'id' => $id,
                'table_id' => 1,
                'seat_id' => $seatId,
                'scope_key' => $seatId === null ? 'table' : 'seat:' . $seatId,
                'code' => $code,
                'position' => 0,
            ]);
        }

        return $zones;
    }

    /**
     * Экземпляры хот-сит-стола: рубашки в руках 1 и 2, открытая карта стека.
     *
     * @return array<int, CardInstanceRecord> Экземпляры.
     */
    private function hotSeatInstances(): array
    {
        $rows = [
            [1, 10, 1, 1, false, 1],
            [2, 11, 2, 2, false, 2],
            [5, 12, null, null, true, 5],
        ];
        $instances = [];
        foreach ($rows as [$id, $zoneId, $controller, $owner, $faceUp, $definitionId]) {
            $instances[] = CardInstanceRecord::fromNormalized([
                'id' => $id,
                'zone_id' => $zoneId,
                'definition_id' => $definitionId,
                'source_instance_id' => null,
                'owner_seat_id' => $owner,
                'controller_seat_id' => $controller,
                'face_up' => $faceUp,
                'rotated' => false,
                'is_token' => false,
                'position' => $id,
            ]);
        }

        return $instances;
    }

    /**
     * Запись счётчика.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param string $targetType Вид цели.
     * @param int $targetId Id цели.
     * @param string $type Тип.
     * @param int $count Число.
     *
     * @return CardCounterRecord Запись.
     */
    private function counter(
        int $id,
        int $tableId,
        string $targetType,
        int $targetId,
        string $type,
        int $count,
    ): CardCounterRecord {
        return CardCounterRecord::fromNormalized([
            'id' => $id,
            'table_id' => $tableId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'type' => $type,
            'count' => $count,
        ]);
    }

    /**
     * Запись оверрайда.
     *
     * @param int $id Id.
     * @param int $instanceId Экземпляр.
     * @param string $field Поле.
     * @param mixed $value Значение.
     * @param string $until Срок.
     *
     * @return CardOverrideRecord Запись.
     */
    private function override(int $id, int $instanceId, string $field, mixed $value, string $until): CardOverrideRecord
    {
        return CardOverrideRecord::fromNormalized([
            'id' => $id,
            'instance_id' => $instanceId,
            'field' => $field,
            'value' => $value,
            'until' => $until,
        ]);
    }

    /**
     * Запись связи.
     *
     * @param int $id Id.
     * @param int $parentId Родитель.
     * @param int $childId Потомок.
     * @param string $kind Вид.
     * @param int $position Позиция.
     *
     * @return CardLinkRecord Запись.
     */
    private function link(int $id, int $parentId, int $childId, string $kind, int $position): CardLinkRecord
    {
        return CardLinkRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'parent_instance_id' => $parentId,
            'child_instance_id' => $childId,
            'kind' => $kind,
            'position' => $position,
        ]);
    }

    /**
     * Снимок running.
     *
     * @param RuleSetRecord $manifest Манифест.
     *
     * @return CardTableSnapshot Снимок.
     */
    private function runningSnapshot(RuleSetRecord $manifest, string $access = 'host'): CardTableSnapshot
    {
        return $this->snapshot($manifest, 'running', $access, $this->runningZones(), $this->runningInstances());
    }

    /**
     * Снимок с заданными статусом/доступом.
     *
     * @param RuleSetRecord $manifest Манифест.
     * @param string $status Статус.
     * @param string $access Доступ.
     * @param array<int, CardZoneRecord> $zones Зоны.
     * @param array<int, CardInstanceRecord>|array<int, TableSetupChoiceRecord> $rows Экземпляры/выборы.
     * @param array<int, CardCounterRecord> $counters Счётчики.
     * @param array<int, CardOverrideRecord> $overrides Оверрайды.
     * @param array<int, CardLinkRecord> $links Связи.
     *
     * @return CardTableSnapshot Снимок.
     */
    private function snapshot(
        RuleSetRecord $manifest,
        string $status,
        string $access,
        array $zones,
        array $rows,
        array $counters = [],
        array $overrides = [],
        array $links = [],
    ): CardTableSnapshot {
        $table = CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => $status,
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => 1,
            'round' => 0,
            'phase' => '',
            'hot_seat' => false,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(2),
        ]);
        $seats = [
            CardTableSeatRecord::fromNormalized([
                'id' => 1, 'table_id' => 1, 'user_id' => 1, 'reserved_user_id' => null, 'position' => 1, 'deck_id' => 1,
            ]),
            CardTableSeatRecord::fromNormalized([
                'id' => 2, 'table_id' => 1, 'user_id' => 2, 'reserved_user_id' => null, 'position' => 2, 'deck_id' => 1,
            ]),
        ];
        $choices = [];
        $instances = [];
        foreach ($rows as $row) {
            if ($row instanceof TableSetupChoiceRecord) {
                $choices[] = $row;
            } else {
                $instances[] = $row;
            }
        }

        $activeSeatId = null;
        if ($access === 'host') {
            $activeSeatId = 1;
        } elseif ($access === 'seat') {
            $activeSeatId = 2;
        }

        return new CardTableSnapshot(
            $table,
            $seats,
            $choices,
            $zones,
            $instances,
            $manifest,
            $access,
            $counters,
            $overrides,
            $links,
            $activeSeatId,
        );
    }

    /**
     * Зоны running.
     *
     * @return array<int, CardZoneRecord> Зоны.
     */
    private function runningZones(): array
    {
        $rows = [
            [10, 1, 'hand'],
            [11, 2, 'hand'],
            [12, null, 'stack'],
            [13, 2, 'graveyard'],
            [14, 1, 'graveyard'],
        ];
        $zones = [];
        foreach ($rows as [$id, $seatId, $code]) {
            $zones[] = CardZoneRecord::fromNormalized([
                'id' => $id,
                'table_id' => 1,
                'seat_id' => $seatId,
                'scope_key' => $seatId === null ? 'table' : 'seat:' . $seatId,
                'code' => $code,
                'position' => 0,
            ]);
        }

        return $zones;
    }

    /**
     * Экземпляры running.
     *
     * @return array<int, CardInstanceRecord> Экземпляры.
     */
    private function runningInstances(): array
    {
        $rows = [
            [1, 10, 1, 1, false, 1],
            [2, 11, 2, 2, false, 2],
            [3, 12, null, null, false, 3],
            [4, 12, 2, 2, false, 4],
            [5, 12, null, null, true, 5],
            [6, 13, 2, 2, true, 1],
            [7, 14, 1, 1, true, 2],
            [8, 13, 2, 2, false, 1],
        ];
        $instances = [];
        foreach ($rows as [$id, $zoneId, $controller, $owner, $faceUp, $definitionId]) {
            $instances[] = CardInstanceRecord::fromNormalized([
                'id' => $id,
                'zone_id' => $zoneId,
                'definition_id' => $definitionId,
                'source_instance_id' => null,
                'owner_seat_id' => $owner,
                'controller_seat_id' => $controller,
                'face_up' => $faceUp,
                'rotated' => false,
                'is_token' => false,
                'position' => $id,
            ]);
        }

        return $instances;
    }

    /**
     * Строка сетапа.
     *
     * @param int $id Id.
     * @param int $seatId Стул.
     * @param string $zoneCode Зона.
     * @param int $definitionId Определение.
     *
     * @return TableSetupChoiceRecord Запись.
     */
    private function choice(int $id, int $seatId, string $zoneCode, int $definitionId): TableSetupChoiceRecord
    {
        return TableSetupChoiceRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'seat_id' => $seatId,
            'scope_key' => 'seat:' . $seatId,
            'zone_code' => $zoneCode,
            'definition_id' => $definitionId,
            'position' => 0,
        ]);
    }

    /**
     * Правила с моком учёток.
     *
     * @param RuleSetRecord $manifest Манифест.
     *
     * @return CardTableRules Правила.
     */
    private function rules(RuleSetRecord $manifest): CardTableRules
    {
        $users = $this->createMock(IUserAccounts::class);
        $users->method('getByIds')->willReturn([]);
        $validator = new RuleSetManifestValidator();
        $store = new InMemoryOpenedRecords([
            [
                'id' => $manifest->getId(),
                'code' => $manifest->getCode(),
                'manifest' => $manifest->getManifest()->toArray(),
                'active' => true,
            ],
        ]);
        $manifests = new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());

        return new CardTableRules($manifests, $users);
    }

    /**
     * Запись манифеста dki.
     *
     * @param array<string, mixed> $data Данные.
     *
     * @return RuleSetRecord Запись.
     */
    private function manifestRecord(array $data): RuleSetRecord
    {
        $validator = new RuleSetManifestValidator();
        $store = new InMemoryOpenedRecords([
            [
                'id' => 1,
                'code' => 'dki',
                'manifest' => $validator->validateManifest($data)->toArray(),
                'active' => true,
            ],
        ]);
        $manifests = new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());

        return $manifests->getByCode('dki');
    }
}
