<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Cards\CardSet\Service\CardPublicImages;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FilePublicBytes;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\File\Tests\Fixture\ByteCapture;
use Mifrial\Core\File\Tests\Fixture\FakeFileStorage;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Service\Dispatcher;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;

final class CardDeckHttpMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?IUserAccounts $userAccounts = null;

    private ?ISmartTableGateway $gateway = null;

    /**
     * MySQL или skip; ставит все таблицы Cards.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectPorts();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Cards tests');
        }

        $connection = $this->connection();
        $tables = array_merge(
            ['user', 'file'],
            array_map(
                static fn (string $tableClass): string => (new $tableClass())->getName(),
                CardsMysqlTables::getTableClasses(),
            ),
        );
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            'cards_decks',
            $tables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
            },
        );
    }

    /**
     * Сносит таблицы Cards после теста.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->gateway instanceof ISmartTableGateway) {
            CardsMysqlTables::drop($this->gateway);
        }
    }

    /**
     * Публичное чтение, фильтры, пагинация и detail гостя.
     *
     * @return void
     */
    public function testPublicReadFiltersAndDetail(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $dkiSet = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI набор'])['data'];
        $hero = $this->createTypedCard($dkiSet['id'], ['hero'], 'Герой', [
            'hp' => 1,
            'attack_base' => 1,
            'mana_max' => 1,
            'leadership_max' => 1,
            'abilities' => '<p>a</p>',
            'xp' => '<p>x</p>',
        ]);
        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel набор'])['data'];
        $fighter = $this->createTypedCard($duelSet['id'], ['fighter'], 'Боец', [
            'might' => 3,
            'rules' => '<p>x</p>',
        ]);

        $first = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => '  Колода Аллады  ',
        ]);
        self::assertTrue($first['success']);
        self::assertSame(
            ['id', 'ownerId', 'ruleset', 'mode', 'name', 'active', 'createdAt', 'updatedAt'],
            array_keys($first['data']),
        );
        self::assertSame($alice, $first['data']['ownerId']);
        self::assertSame('Колода Аллады', $first['data']['name']);
        $deckId = $first['data']['id'];
        self::assertTrue($this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $hero, 'count' => 2]],
        ])['success']);

        $this->setActor($bob, [CardPermissionKeys::DECK_CREATE]);
        $second = $this->dispatch('cardDeck.create', ['ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Дуэль Боба']);
        self::assertTrue($second['success']);
        $secondId = $second['data']['id'];
        self::assertTrue($this->dispatch('cardDeck.updateEntries', [
            'id' => $secondId,
            'entries' => [['definitionId' => $fighter, 'count' => 1]],
        ])['success']);

        $this->setActor(0);
        $page = $this->dispatch('cardDeck.findPage', null);
        self::assertTrue($page['success']);
        self::assertSame(2, $page['data']['total']);
        self::assertSame($deckId, $page['data']['items'][0]['id']);
        self::assertSame($secondId, $page['data']['items'][1]['id']);

        self::assertSame(1, $this->dispatch('cardDeck.findPage', ['q' => 'аллад'])['data']['total']);
        self::assertSame(1, $this->dispatch('cardDeck.findPage', ['ruleset' => 'duel'])['data']['total']);
        self::assertSame(1, $this->dispatch('cardDeck.findPage', ['mode' => 'commander'])['data']['total']);
        self::assertSame(1, $this->dispatch('cardDeck.findPage', ['ownerId' => $bob])['data']['total']);
        $paged = $this->dispatch('cardDeck.findPage', ['limit' => 1, 'offset' => 1]);
        self::assertSame(2, $paged['data']['total']);
        self::assertSame($secondId, $paged['data']['items'][0]['id']);

        $detail = $this->dispatch('cardDeck.get', ['id' => $deckId]);
        self::assertTrue($detail['success']);
        self::assertSame(['deck', 'entries'], array_keys($detail['data']));
        self::assertSame($first['data'], $detail['data']['deck']);
        self::assertCount(1, $detail['data']['entries']);
        $entry = $detail['data']['entries'][0];
        self::assertSame(
            ['deckId', 'definitionId', 'count', 'sectionCode', 'definition', 'setName', 'setActive'],
            array_keys($entry),
        );
        self::assertSame($hero, $entry['definitionId']);
        self::assertSame(2, $entry['count']);
        self::assertSame('DKI набор', $entry['setName']);
        self::assertTrue($entry['setActive']);
        self::assertSame(
            ['id', 'setId', 'ruleset', 'form', 'types', 'name', 'fields', 'imageId', 'imageDisplay', 'startingCards', 'startingCounters', 'requiredCards', 'deckable', 'active', 'createdAt', 'updatedAt', 'image', 'files'],
            array_keys($entry['definition']),
        );
        self::assertTrue($entry['definition']['active']);
        self::assertSame('dki', $entry['definition']['ruleset']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardDeck.get', ['id' => 99999])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardDeck.findPage', ['limit' => 0])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.findPage', ['nope' => 1])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.get', ['id' => '1'])['error']['code']);
    }

    /**
     * Права, владение, неизменяемость типа, мягкое удаление и внутренний порт.
     *
     * @return void
     */
    public function testOwnershipRightsTypeAndSoftDelete(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $payload = ['ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Колода'];
        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardDeck.create', $payload)['error']['code']);
        $this->setActor($alice);
        self::assertSame('AUTH_DENIED', $this->dispatch('cardDeck.create', $payload)['error']['code']);
        $this->setActor($alice, [CardPermissionKeys::DECK_CREATE]);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardDeck.create', [
            'ruleset' => 'nope',
            'mode' => 'commander',
            'name' => 'Колода',
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'arena',
            'name' => 'Колода',
        ])['error']['code']);
        self::assertSame('mode', $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'arena',
            'name' => 'Колода',
        ])['error']['details']['field'] ?? null);
        self::assertSame('name', $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => '   ',
        ])['error']['details']['field'] ?? null);
        self::assertSame('name', $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => str_repeat('a', 256),
        ])['error']['details']['field'] ?? null);

        $admin = $this->admin();
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $admin->setActive($duelId, false);
        $inactiveRuleset = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Колода',
        ]);
        self::assertSame('CARD_INVALID', $inactiveRuleset['error']['code']);
        self::assertSame('ruleset', $inactiveRuleset['error']['details']['field'] ?? null);
        $admin->setActive($duelId, true);
        $duelRecord = $this->cardManifests()->getByCode('duel');
        $manifestData = $duelRecord->getManifest()->toArray();
        $manifestData['modes'][0]['active'] = false;
        $admin->update($duelId, $manifestData);
        $inactiveMode = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Колода',
        ]);
        self::assertSame('CARD_INVALID', $inactiveMode['error']['code']);
        self::assertSame('mode', $inactiveMode['error']['details']['field'] ?? null);
        $manifestData['modes'][0]['active'] = true;
        $admin->update($duelId, $manifestData);

        $created = $this->dispatch('cardDeck.create', $payload);
        self::assertTrue($created['success']);
        $deckId = $created['data']['id'];

        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.update', [
            'id' => $deckId,
            'name' => 'Новое',
            'ruleset' => 'duel',
        ])['error']['code']);
        $this->setActor($bob);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.update', [
            'id' => $deckId,
            'name' => 'Чужая',
        ])['error']['code']);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.deactivate', ['id' => $deckId])['error']['code']);
        $this->setActor($alice);
        $updated = $this->dispatch('cardDeck.update', ['id' => $deckId, 'name' => ' Новое имя ']);
        self::assertTrue($updated['success']);
        self::assertSame('Новое имя', $updated['data']['name']);
        self::assertSame('dki', $updated['data']['ruleset']);
        self::assertSame('commander', $updated['data']['mode']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardDeck.update', [
            'id' => 99999,
            'name' => 'X',
        ])['error']['code']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI'])['data']['id'];
        $entryCard = $this->createTypedCard($setId, ['hero'], 'Герой', [
            'hp' => 1,
            'attack_base' => 1,
            'mana_max' => 1,
            'leadership_max' => 1,
            'abilities' => '<p>a</p>',
            'xp' => '<p>x</p>',
        ]);
        $filled = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $entryCard, 'count' => 2]],
        ]);
        self::assertTrue($filled['success']);
        self::assertCount(1, $filled['data']['entries']);

        $deactivated = $this->dispatch('cardDeck.deactivate', ['id' => $deckId]);
        self::assertTrue($deactivated['success']);
        self::assertNull($deactivated['data']);
        self::assertTrue($this->dispatch('cardDeck.deactivate', ['id' => $deckId])['success']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardDeck.update', [
            'id' => $deckId,
            'name' => 'Нельзя',
        ])['error']['code']);
        $this->setActor(0);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardDeck.get', ['id' => $deckId])['error']['code']);
        self::assertSame(0, $this->dispatch('cardDeck.findPage', null)['data']['total']);
        $deckRow = $this->gateway()->open(CardDeckTable::class)
            ->records()->getById($deckId);
        self::assertIsArray($deckRow);
        self::assertFalse($deckRow['active'] ?? null);
        $decks = $this->cardDecks();
        self::assertFalse($decks->getDeck($deckId, true)->isActive());
        $entries = $decks->findDeckEntries($deckId);
        self::assertCount(1, $entries);
        self::assertSame($entryCard, $entries[0]->getDefinitionId());
        self::assertSame(2, $entries[0]->getCount());
        $entryRows = $this->gateway()->open(CardDeckEntryTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=deck_id' => $deckId],
                'sort' => ['id' => 'asc'],
                'limit' => 10,
            ]),
        )->rows();
        self::assertCount(1, $entryRows);
        self::assertSame($entryCard, $entryRows[0]['definition_id'] ?? null);
        $this->setActor($alice, [CardPermissionKeys::DECK_CREATE]);
        $next = $this->dispatch('cardDeck.create', $payload);
        self::assertTrue($next['success']);
        self::assertGreaterThan($deckId, $next['data']['id']);
        $nextDeckId = $next['data']['id'];

        $bypass = $this->addUser('bypass');
        $this->setActor($bypass, [], true);
        $bypassCreated = $this->dispatch('cardDeck.create', $payload);
        self::assertTrue($bypassCreated['success']);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.update', [
            'id' => $nextDeckId,
            'name' => 'Чужая',
        ])['error']['code']);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.deactivate', [
            'id' => $nextDeckId,
        ])['error']['code']);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.updateEntries', [
            'id' => $nextDeckId,
            'entries' => new JsonObject([]),
        ])['error']['code']);

        $this->setActor(0);
        $csrfRoutes = $this->application()->getModuleManager()->getRoutes();
        foreach (['cardDeck.findPage', 'cardDeck.get', 'cardDeck.create', 'cardDeck.update', 'cardDeck.deactivate', 'cardDeck.updateEntries'] as $route) {
            self::assertTrue(isset($csrfRoutes[$route]));
            self::assertTrue($csrfRoutes[$route]['csrf'] ?? false);
        }
    }

    /**
     * HTTP-граница entries, состав, мульти-наборы, дубли, количества и unique БД.
     *
     * @return void
     */
    public function testEntriesCompositionMultiSetAndErrors(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $set1 = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI 1'])['data']['id'];
        $set2 = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI 2'])['data']['id'];
        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $heroFields = [
            'hp' => 1,
            'attack_base' => 1,
            'mana_max' => 1,
            'leadership_max' => 1,
            'abilities' => '<p>a</p>',
            'xp' => '<p>x</p>',
        ];
        $cardA = $this->createTypedCard($set1, ['hero'], 'Герой A', $heroFields);
        $cardB = $this->createTypedCard($set2, ['hero'], 'Герой B', $heroFields);
        $duelCard = $this->createTypedCard($duelSet, ['fighter'], 'Боец', ['might' => 3, 'rules' => '<p>x</p>']);
        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Колода',
        ])['data']['id'];

        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [],
        ])['error']['code']);
        $this->setActor($alice);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardDeck.updateEntries', [
            'id' => 999999,
            'entries' => new JsonObject([]),
        ])['error']['code']);
        $this->setActor($bob);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => new JsonObject([]),
        ])['error']['code']);
        self::assertSame('CARD_DECK_DENIED', $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [],
        ])['error']['code']);
        $this->setActor($alice);

        $empty = $this->dispatch('cardDeck.updateEntries', ['id' => $deckId, 'entries' => []]);
        self::assertTrue($empty['success']);
        self::assertSame([], $empty['data']['entries']);
        $objectEntries = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => new JsonObject([]),
        ]);
        self::assertSame('CARD_INVALID', $objectEntries['error']['code']);
        self::assertSame('entries', $objectEntries['error']['details']['field'] ?? null);
        $assocEntries = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => ['a' => ['definitionId' => $cardA, 'count' => 1]],
        ]);
        self::assertSame('CARD_INVALID', $assocEntries['error']['code']);
        self::assertSame('entries', $assocEntries['error']['details']['field'] ?? null);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [],
            'extra' => 1,
        ])['error']['code']);

        $filled = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $cardA, 'count' => 2],
                ['definitionId' => $cardB, 'count' => 4],
            ],
        ]);
        self::assertTrue($filled['success']);
        self::assertCount(2, $filled['data']['entries']);
        self::assertSame('DKI 1', $filled['data']['entries'][0]['setName']);
        self::assertSame('DKI 2', $filled['data']['entries'][1]['setName']);
        self::assertSame([2, 4], array_column($filled['data']['entries'], 'count'));

        $duplicate = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $cardA, 'count' => 1],
                ['definitionId' => $cardA, 'count' => 2],
            ],
        ]);
        self::assertSame('CARD_INVALID', $duplicate['error']['code']);
        self::assertSame('entries.1.definitionId', $duplicate['error']['details']['field'] ?? null);
        $zero = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $cardA, 'count' => 0]],
        ]);
        self::assertSame('CARD_INVALID', $zero['error']['code']);
        self::assertSame('entries.0.count', $zero['error']['details']['field'] ?? null);
        $negative = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $cardA, 'count' => -1]],
        ]);
        self::assertSame('CARD_INVALID', $negative['error']['code']);
        $stringCount = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $cardA, 'count' => '2']],
        ]);
        self::assertSame('CARD_INVALID', $stringCount['error']['code']);
        self::assertSame('entries.0.count', $stringCount['error']['details']['field'] ?? null);
        $otherSet = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $duelCard, 'count' => 1]],
        ]);
        self::assertSame('CARD_INVALID', $otherSet['error']['code']);
        self::assertSame('entries.0.definitionId', $otherSet['error']['details']['field'] ?? null);
        $missing = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => 999999, 'count' => 1]],
        ]);
        self::assertSame('CARD_INVALID', $missing['error']['code']);
        self::assertSame('entries.0.definitionId', $missing['error']['details']['field'] ?? null);

        // Механика не проверяется: большое количество и несколько копий проходят.
        $large = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $cardA, 'count' => 500],
                ['definitionId' => $cardB, 'count' => 2147483647],
            ],
        ]);
        self::assertTrue($large['success']);
        $rowsBefore = $this->gateway()->open(CardDeckEntryTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=deck_id' => $deckId],
                'sort' => ['id' => 'asc'],
                'limit' => 10,
            ]),
        )->rows();
        $idsBefore = array_column($rowsBefore, 'id');

        $replaced = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [['definitionId' => $cardB, 'count' => 5]],
        ]);
        self::assertTrue($replaced['success']);
        self::assertCount(1, $replaced['data']['entries']);
        self::assertSame(5, $replaced['data']['entries'][0]['count']);
        $rowsAfter = $this->gateway()->open(CardDeckEntryTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=deck_id' => $deckId],
                'sort' => ['id' => 'asc'],
                'limit' => 10,
            ]),
        )->rows();
        self::assertSame([$idsBefore[1]], array_column($rowsAfter, 'id'));

        try {
            $this->gateway()->open(CardDeckEntryTable::class)->records()->add([
                'deck_id' => $deckId,
                'definition_id' => $cardB,
                'count' => 1,
            ]);
            self::fail('Ожидался unique constraint');
        } catch (UniqueConstraintException) {
            self::assertTrue(true);
        }

        $this->setActor($alice);
        $this->dispatch('cardDeck.deactivate', ['id' => $deckId]);
        self::assertSame('CARD_INVALID', $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [],
        ])['error']['code']);
    }

    /**
     * Stale-карты/наборы, картинки, no-op при выключенной системе/режиме.
     *
     * @return void
     */
    public function testStaleEntriesImagesAndDisabledType(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $storage = new FakeFileStorage();
        $fileId = $this->seedFile($alice, $storage, false);
        $set = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI'])['data']['id'];
        $secondSet = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI 2'])['data']['id'];
        $heroFields = [
            'hp' => 1,
            'attack_base' => 1,
            'mana_max' => 1,
            'leadership_max' => 1,
            'abilities' => '<p>a</p>',
            'xp' => '<p>x</p>',
        ];
        $cardA = $this->createTypedCard($set, ['hero'], 'Герой', $heroFields);
        $cardB = $this->createTypedCard($set, ['hero'], 'Герой 2', $heroFields);
        $cardC = $this->createTypedCard($secondSet, ['hero'], 'Герой 3', $heroFields);
        $imageCard = $this->dispatch('card.create', [
            'setId' => $set,
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ])['data']['id'];
        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Колода',
        ])['data']['id'];
        $this->assertUpdateEntries($deckId, [
            ['definitionId' => $cardA, 'count' => 2],
            ['definitionId' => $cardB, 'count' => 3],
            ['definitionId' => $imageCard, 'count' => 1],
        ]);

        $this->setActor($alice);
        self::assertTrue($this->dispatch('card.deactivate', ['id' => $cardA])['success']);
        self::assertTrue($this->dispatch('card.deactivate', ['id' => $imageCard])['success']);
        self::assertTrue($this->dispatch('cardSet.deactivate', ['setId' => $set])['success']);
        $detail = $this->dispatch('cardDeck.get', ['id' => $deckId]);
        self::assertTrue($detail['success']);
        $byDefinition = [];
        foreach ($detail['data']['entries'] as $entry) {
            $byDefinition[$entry['definitionId']] = $entry;
        }
        self::assertFalse($byDefinition[$cardA]['definition']['active']);
        self::assertFalse($byDefinition[$cardB]['setActive']);
        self::assertFalse($byDefinition[$imageCard]['definition']['active']);
        self::assertSame($fileId, $byDefinition[$imageCard]['definition']['image']['id']);

        $this->setActor(0);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('card.get', ['id' => $cardA])['error']['code']);
        $capture = new ByteCapture();
        $this->publicImages($storage, $capture)->emitImage($fileId, null);
        self::assertSame(404, $capture->statusCode);

        $this->setActor($alice);
        $this->assertUpdateEntries($deckId, [
            ['definitionId' => $cardA, 'count' => 2],
            ['definitionId' => $cardB, 'count' => 3],
            ['definitionId' => $imageCard, 'count' => 1],
            ['definitionId' => $cardC, 'count' => 1],
        ]);
        $badCount = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $cardA, 'count' => 1],
                ['definitionId' => $cardB, 'count' => 3],
                ['definitionId' => $imageCard, 'count' => 1],
                ['definitionId' => $cardC, 'count' => 1],
            ],
        ]);
        self::assertSame('CARD_INVALID', $badCount['error']['code']);
        self::assertSame('entries.0.count', $badCount['error']['details']['field'] ?? null);

        $this->assertUpdateEntries($deckId, [
            ['definitionId' => $cardB, 'count' => 3],
            ['definitionId' => $imageCard, 'count' => 1],
            ['definitionId' => $cardC, 'count' => 2],
        ]);
        $readd = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $cardA, 'count' => 2],
                ['definitionId' => $cardB, 'count' => 3],
                ['definitionId' => $imageCard, 'count' => 1],
                ['definitionId' => $cardC, 'count' => 2],
            ],
        ]);
        self::assertSame('CARD_INVALID', $readd['error']['code']);
        self::assertSame('entries.0.definitionId', $readd['error']['details']['field'] ?? null);

        // Выключаем систему: чтение/переименование/no-op разрешены, изменения состава — нет.
        $this->setActor($alice);
        $admin = $this->admin();
        $dkiId = $this->cardManifests()->getByCode('dki')->getId();
        $admin->setActive($dkiId, false);
        $this->setActor(0);
        self::assertTrue($this->dispatch('cardDeck.get', ['id' => $deckId])['success']);
        $byCode = $this->dispatch('card.getRulesetByCode', ['code' => 'dki']);
        self::assertTrue($byCode['success']);
        self::assertFalse($byCode['data']['active']);
        $this->setActor($alice);
        self::assertTrue($this->dispatch('cardDeck.update', ['id' => $deckId, 'name' => 'Новое'])['success']);
        $this->assertUpdateEntries($deckId, [
            ['definitionId' => $cardC, 'count' => 2],
            ['definitionId' => $cardB, 'count' => 3],
            ['definitionId' => $imageCard, 'count' => 1],
        ]);
        foreach ([
            [],
            [
                ['definitionId' => $cardC, 'count' => 3],
                ['definitionId' => $cardB, 'count' => 3],
                ['definitionId' => $imageCard, 'count' => 1],
            ],
            [
                ['definitionId' => $cardC, 'count' => 2],
                ['definitionId' => $cardB, 'count' => 3],
                ['definitionId' => $imageCard, 'count' => 1],
                ['definitionId' => $cardA, 'count' => 1],
            ],
        ] as $entries) {
            $failure = $this->dispatch('cardDeck.updateEntries', ['id' => $deckId, 'entries' => $entries]);
            self::assertSame('CARD_INVALID', $failure['error']['code']);
            self::assertSame('ruleset', $failure['error']['details']['field'] ?? null);
        }

        $admin->setActive($dkiId, true);
        $dkiRecord = $this->cardManifests()->getByCode('dki');
        $manifestData = $dkiRecord->getManifest()->toArray();
        $manifestData['modes'][0]['active'] = false;
        $admin->update($dkiId, $manifestData);
        $this->setActor(0);
        self::assertTrue($this->dispatch('cardDeck.get', ['id' => $deckId])['success']);
        $this->setActor($alice);
        $this->assertUpdateEntries($deckId, [
            ['definitionId' => $cardC, 'count' => 2],
            ['definitionId' => $cardB, 'count' => 3],
            ['definitionId' => $imageCard, 'count' => 1],
        ]);
        $modeFailure = $this->dispatch('cardDeck.updateEntries', ['id' => $deckId, 'entries' => []]);
        self::assertSame('CARD_INVALID', $modeFailure['error']['code']);
        self::assertSame('mode', $modeFailure['error']['details']['field'] ?? null);
    }

    /**
     * Выключенный тип в манифесте: существующая карта читается в detail, новая запрещена.
     *
     * @return void
     */
    public function testInactiveTypeProjectionInDeck(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $set = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI'])['data']['id'];
        $wall = $this->createTypedCard($set, ['wall'], 'Стена', [
            'wall' => 2,
            'description' => '<p>Стена</p>',
        ]);
        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Колода',
        ])['data']['id'];
        $this->assertUpdateEntries($deckId, [['definitionId' => $wall, 'count' => 1]]);

        $admin = $this->admin();
        $dkiRecord = $this->cardManifests()->getByCode('dki');
        $manifestData = $dkiRecord->getManifest()->toArray();
        foreach ($manifestData['types'] as &$type) {
            if (($type['code'] ?? null) === 'wall') {
                $type['active'] = false;
            }
        }
        unset($type);
        $admin->update($dkiRecord->getId(), $manifestData);

        $this->setActor(0);
        $detail = $this->dispatch('cardDeck.get', ['id' => $deckId]);
        self::assertTrue($detail['success']);
        $definition = $detail['data']['entries'][0]['definition'];
        self::assertSame(['wall'], $definition['types']);
        self::assertSame('Стена', $definition['name']);
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $newInactive = $this->dispatch('card.create', [
            'setId' => $set,
            'form' => 'typed',
            'types' => ['wall'],
            'name' => 'Нельзя',
            'fields' => new JsonObject(['wall' => 1, 'description' => '<p>x</p>']),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $newInactive['error']['code']);
    }

    /**
     * Кандидаты секции: фильтр до пагинации, мульти-наборы, тир, требования и deckable.
     *
     * @return void
     */
    public function testDeckCandidateFiltersPaginationAndParity(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        $set1 = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI 1'])['data']['id'];
        $set2 = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI 2'])['data']['id'];
        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $heroFields = [
            'hp' => 1,
            'attack_base' => 1,
            'mana_max' => 1,
            'leadership_max' => 1,
            'abilities' => '<p>a</p>',
            'xp' => '<p>x</p>',
        ];

        for ($index = 0; $index < 14; $index++) {
            $this->createTypedCard($set1, ['artifact'], 'Заполнитель ' . $index, [
                'mana_cost' => '1',
                'description' => '<p>шум</p>',
            ]);
        }

        $heroA = $this->createTypedCard($set1, ['hero'], 'Некромант', $heroFields);
        $heroB = $this->createTypedCard($set2, ['hero'], 'Фея', $heroFields);
        $hiddenHero = $this->createTypedCard($set2, ['hero'], 'Скрытый', $heroFields, ['deckable' => false]);
        $talent1 = $this->createTypedCard($set1, ['talent'], 'Талант I', [
            'tier' => 1,
            'bonus' => 'б',
            'effect' => '<p>э</p>',
            'xp' => '<p>0</p>',
        ]);
        $talent2 = $this->createTypedCard($set2, ['talent'], 'Талант II', [
            'tier' => 2,
            'bonus' => 'б',
            'effect' => '<p>э</p>',
            'xp' => '<p>0</p>',
        ]);
        $dependent = $this->createTypedCard($set2, ['artifact'], 'Требующий', [
            'mana_cost' => '1',
            'description' => '<p>нужен герой</p>',
        ], ['requiredCards' => [$heroA]]);
        $duelCard = $this->createTypedCard($duelSet, ['fighter'], 'Боец', [
            'might' => 3,
            'rules' => '<p>x</p>',
        ]);

        $this->setActor(0);
        $firstPage = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'limit' => 1,
            'offset' => 0,
        ]);
        self::assertTrue($firstPage['success'], json_encode($firstPage, JSON_UNESCAPED_UNICODE) ?: 'findCandidates failed');
        self::assertSame(2, $firstPage['data']['total']);
        self::assertCount(1, $firstPage['data']['items']);
        self::assertSame($heroA, $firstPage['data']['items'][0]['id']);
        self::assertSame(['hero'], $firstPage['data']['items'][0]['types']);

        $secondPage = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'limit' => 1,
            'offset' => 1,
        ]);
        self::assertSame(2, $secondPage['data']['total']);
        self::assertSame($heroB, $secondPage['data']['items'][0]['id']);
        self::assertNotSame($hiddenHero, $secondPage['data']['items'][0]['id']);

        self::assertSame(1, $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'setId' => $set2,
        ])['data']['total']);
        $search = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'q' => ' фея ',
        ]);
        self::assertSame(1, $search['data']['total']);
        self::assertSame($heroB, $search['data']['items'][0]['id']);
        self::assertSame(2, $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'form' => 'typed',
        ])['data']['total']);
        self::assertSame(0, $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'form' => 'image',
        ])['data']['total']);

        $tierOne = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'talents1',
        ]);
        self::assertSame(1, $tierOne['data']['total']);
        self::assertSame($talent1, $tierOne['data']['items'][0]['id']);
        $tierTwo = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'talents2',
        ]);
        self::assertSame(1, $tierTwo['data']['total']);
        self::assertSame($talent2, $tierTwo['data']['items'][0]['id']);

        $withoutPresent = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'library',
            'q' => 'требующий',
        ]);
        self::assertSame(0, $withoutPresent['data']['total']);
        $withPresent = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'library',
            'q' => 'требующий',
            'presentDefinitionIds' => [$heroA],
        ]);
        self::assertSame(1, $withPresent['data']['total']);
        self::assertSame($dependent, $withPresent['data']['items'][0]['id']);

        $library = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'library',
            'limit' => 100,
        ]);
        self::assertGreaterThanOrEqual(14, $library['data']['total']);
        self::assertNotContains($heroA, array_column($library['data']['items'], 'id'));
        self::assertNotContains($talent1, array_column($library['data']['items'], 'id'));
        self::assertNotContains($duelCard, array_column($library['data']['items'], 'id'));

        $commander = $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'commander',
        ]);
        self::assertTrue($commander['success']);
        self::assertGreaterThan(0, $commander['data']['total']);

        foreach ([
            ['ruleset' => '', 'mode' => 'instant', 'sectionCode' => 'hero'],
            ['ruleset' => 'dki', 'mode' => '', 'sectionCode' => 'hero'],
            ['ruleset' => 'dki', 'mode' => 'instant', 'sectionCode' => 'missing'],
            ['ruleset' => 'dki', 'mode' => 'commander', 'sectionCode' => 'hero'],
            ['ruleset' => 'dki', 'mode' => 'instant', 'sectionCode' => 'hero', 'form' => 'bogus'],
            ['ruleset' => 'dki', 'mode' => 'instant', 'sectionCode' => 'hero', 'limit' => 0],
            ['ruleset' => 'dki', 'mode' => 'instant', 'sectionCode' => 'hero', 'presentDefinitionIds' => 'x'],
        ] as $bad) {
            $failure = $this->dispatch('cardDeck.findCandidates', $bad);
            self::assertSame('CARD_INVALID', $failure['error']['code']);
        }
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.findCandidates', [
            'mode' => 'instant',
            'sectionCode' => 'hero',
        ])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
            'extra' => 1,
        ])['error']['code']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE, CardPermissionKeys::DECK_CREATE]);
        self::assertTrue($this->dispatch('card.deactivate', ['id' => $heroB])['success']);
        $this->setActor(0);
        self::assertSame(1, $this->dispatch('cardDeck.findCandidates', [
            'ruleset' => 'dki',
            'mode' => 'instant',
            'sectionCode' => 'hero',
        ])['data']['total']);
    }

    /**
     * Битый stored-манифест даёт CARD_MANIFEST_INVALID; в проде без trace.
     *
     * @return void
     */
    public function testBrokenStoredManifestAndProdEnvelope(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::DECK_CREATE]);
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $this->gateway()->open(CardRulesetTable::class)->records()->update($duelId, ['manifest' => ['code' => 'duel']]);
        $payload = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Колода',
        ]);
        self::assertFalse($payload['success']);
        self::assertSame('CARD_MANIFEST_INVALID', $payload['error']['code']);

        $dispatcher = new Dispatcher(
            $this->application()->getModuleManager(),
            serviceLocator: $this->application()->getLocator(),
            debug: false,
        );
        $prodPayload = $dispatcher->dispatch('cardDeck.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Колода',
        ])->toArray();
        self::assertFalse($prodPayload['success']);
        self::assertSame('CARD_MANIFEST_INVALID', $prodPayload['error']['code']);
        self::assertArrayNotHasKey('trace', $prodPayload['error']);
    }

    /**
     * Проверяет успешную замену состава.
     *
     * @param int $deckId Колода.
     * @param array<int, array{definitionId: int, count: int}> $entries Состав.
     *
     * @return void
     */
    private function assertUpdateEntries(int $deckId, array $entries): void
    {
        $result = $this->dispatch('cardDeck.updateEntries', ['id' => $deckId, 'entries' => $entries]);
        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE) ?: 'updateEntries failed');
        self::assertCount(count($entries), $result['data']['entries']);
    }

    /**
     * Создаёт типизированную карту через HTTP.
     *
     * @param int $setId Набор.
     * @param array<int, string> $types Типы.
     * @param string $name Имя.
     * @param array<string, mixed> $fields Поля.
     * @param array<string, mixed> $extra Дополнительные поля запроса.
     *
     * @return int Id карты.
     */
    private function createTypedCard(
        int $setId,
        array $types,
        string $name,
        array $fields,
        array $extra = [],
    ): int {
        $card = $this->dispatch('card.create', array_merge([
            'setId' => $setId,
            'form' => 'typed',
            'types' => $types,
            'name' => $name,
            'fields' => new JsonObject($fields),
            'imageId' => null,
        ], $extra));
        self::assertTrue($card['success'], json_encode($card, JSON_UNESCAPED_UNICODE) ?: 'card.create failed');

        return $card['data']['id'];
    }

    /**
     * Создаёт dki и duel манифесты.
     *
     * @return void
     */
    private function seedManifests(): void
    {
        $manifests = $this->cardManifests();
        $manifests->ensureManifest($manifests->validateManifest(DkiManifest::data()));
        $manifests->ensureManifest($manifests->validateManifest(DuelManifest::data()));
    }

    /**
     * Создаёт строку файла и кладёт байты в хранилище.
     *
     * @param int $ownerId Владелец.
     * @param FakeFileStorage $storage Хранилище.
     * @param bool $archive Архив.
     *
     * @return int Id файла.
     */
    private function seedFile(int $ownerId, FakeFileStorage $storage, bool $archive): int
    {
        $storagePath = 'aa/bb/' . bin2hex(random_bytes(16));
        $storage->addSource('/tmp/source.png', 'abcdef', 'image/png');
        $storage->store('/tmp/source.png', $storagePath);

        return $this->gateway()->open(FileTable::class)->records()->add([
            'public_id' => bin2hex(random_bytes(16)),
            'owner_id' => $ownerId,
            'original_name' => 'card.png',
            'mime' => 'image/png',
            'size' => 6,
            'sha256' => hash('sha256', 'abcdef'),
            'storage_path' => $storagePath,
            'width' => 10,
            'height' => 10,
            'is_archived' => $archive,
            'is_derived' => false,
            'archived_at' => $archive ? DateTime::fromUnix(1) : null,
        ]);
    }

    /**
     * Собирает CardPublicImages на реальных репозиториях.
     *
     * @param FakeFileStorage $storage Хранилище.
     * @param ByteCapture $capture Приёмник.
     *
     * @return CardPublicImages Сервис.
     */
    private function publicImages(FakeFileStorage $storage, ByteCapture $capture): CardPublicImages
    {
        $gateway = $this->gateway();
        $fileRepository = new FileRepository($gateway->open(FileTable::class)->records());

        return new CardPublicImages(
            new CardSetRepository($gateway->open(CardSetTable::class)->records()),
            new CardDefinitionRepository($gateway->open(CardDefinitionTable::class)->records()),
            $this->cardManifests(),
            new FilePublicBytes($fileRepository, $storage, $capture->emitter()),
        );
    }

    /**
     * Админский порт.
     *
     * @return ICardRulesetAdmin Порт.
     */
    private function admin(): ICardRulesetAdmin
    {
        $admin = $this->application()->getLocator()->get(ICardContainer::class)->get(ICardRulesetAdmin::class);
        self::assertInstanceOf(ICardRulesetAdmin::class, $admin);

        return $admin;
    }

    /**
     * Порт манифестов.
     *
     * @return IRuleSetManifests Порт.
     */
    private function cardManifests(): IRuleSetManifests
    {
        $manifests = $this->application()->getLocator()->get(ICardContainer::class)->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);

        return $manifests;
    }

    /**
     * Порт колод.
     *
     * @return ICardDecks Порт.
     */
    private function cardDecks(): ICardDecks
    {
        $decks = $this->application()->getLocator()->get(ICardDeckContainer::class)->get(ICardDecks::class);
        self::assertInstanceOf(ICardDecks::class, $decks);

        return $decks;
    }

    /**
     * Учётка.
     *
     * @param string $login Логин.
     *
     * @return int Id.
     */
    private function addUser(string $login): int
    {
        return $this->userAccounts()->addFromInput(['login' => $login, 'name' => $login]);
    }

    /**
     * Актор HTTP; userId 0 — гость.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $keys Ключи.
     * @param bool $bypass Обход.
     *
     * @return void
     */
    private function setActor(int $userId, array $keys = [], bool $bypass = false): void
    {
        $context = $this->requestContext();
        if ($userId === 0) {
            $context->setActor(null);

            return;
        }

        $context->setActor(new RequestActor($userId, $keys, $bypass));
    }

    /**
     * Action.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->application()->dispatch($action, $payload)->toArray();
    }

    /**
     * Приложение.
     *
     * @return IApplication Приложение.
     */
    private function application(): IApplication
    {
        $application = $this->application;
        self::assertInstanceOf(IApplication::class, $application);

        return $application;
    }

    /**
     * Контекст запроса.
     *
     * @return IRequestContext Контекст.
     */
    private function requestContext(): IRequestContext
    {
        $context = $this->requestContext;
        self::assertInstanceOf(IRequestContext::class, $context);

        return $context;
    }

    /**
     * Учётки.
     *
     * @return IUserAccounts Фасад.
     */
    private function userAccounts(): IUserAccounts
    {
        $accounts = $this->userAccounts;
        self::assertInstanceOf(IUserAccounts::class, $accounts);

        return $accounts;
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        $gateway = $this->gateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway;
    }

    /**
     * Соединение.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    private function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->application()->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
    }

    /**
     * Поднимает приложение.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        $this->requestContext = $application->getLocator()->get(IKernelContainer::class)
            ->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->userAccounts = $application->getLocator()->get(IUserContainer::class)->get(IUserAccounts::class);
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);
        $this->gateway = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $this->gateway);
        $connection = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
    }
}
