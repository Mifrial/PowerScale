<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.FunctionLength.TooLong
// phpcs:disable MifrialCodingStandard.Metrics.CognitiveComplexity.TooComplex
// phpcs:disable MifrialCodingStandard.Metrics.CyclomaticComplexity.TooComplex

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Schema\CardSchema;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\CardDeck\Schema\CardDeckSchema;
use Mifrial\Cards\CardRules\Schema\CardRulesSchema;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Cards\CardSet\Schema\CardSetSchema;
use Mifrial\Cards\CardSet\Service\CardPublicImages;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableDelivery;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSyncClock;
use Mifrial\Cards\CardTable\Schema\CardTableSchema;
use Mifrial\Cards\CardTable\Service\CardTableDeliverySync;
use Mifrial\Cards\CardTable\Service\CardTableDependencyFactory;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Cards\CardTable\Tests\Fixture\SkirmishManifest;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FilePublicBytes;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\File\Tests\Fixture\ByteCapture;
use Mifrial\Core\File\Tests\Fixture\FakeFileStorage;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Http\SseEmitter;
use Mifrial\Core\Kernel\Interface\Http\IHttpRequest;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Chat\Interface\Service\IChats;

/**
 * Приёмка второй TCG-подобной системы правил skirmish только контентом и HTTP.
 */
final class SecondRulesetAcceptanceMysqlTest extends CardTableHttpTestCase
{
    private int $alice = 0;

    private int $bob = 0;

    private int $carol = 0;

    private int $tableId = 0;

    private int $chatId = 0;

    private int $version = 0;

    private int $activeTableId = 0;

    private int $activeChatId = 0;

    /**
     * @var array<string, int>
     */
    private array $ids = [];

    private ?FakeFileStorage $storage = null;

    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_second_ruleset';
    }

    /**
     * Полный цикл campaign: контент, стол, инструменты, SSE, Chat, архив, схема до/после.
     *
     * @return void
     */
    public function testCampaignSecondRulesetFullCycle(): void
    {
        $this->alice = $this->addUser('alice');
        $this->bob = $this->addUser('bob');
        $this->carol = $this->addUser('carol');
        $schemaBefore = $this->schemaSignature();
        self::assertCount(16, CardsMysqlTables::getTableClasses());
        self::assertSame([
            count(CardSchema::getTableClasses()),
            count(CardSetSchema::getTableClasses()),
            count(CardDeckSchema::getTableClasses()),
            count(CardTableSchema::getTableClasses()),
            count(CardRulesSchema::getTableClasses()),
        ], [1, 2, 2, 10, 1]);

        $this->createCampaignContent();
        $this->createCampaignTableAndStart();
        $this->runCampaignPlay();
        $this->runCampaignRoundTokensStack();
        $this->finishCampaignAndVerifyArchive();

        self::assertSame($schemaBefore, $this->schemaSignature());
    }

    /**
     * Режим raid без личных зон/героя/деки и архив.
     *
     * @return void
     */
    public function testRaidSecondRulesetWithoutDecks(): void
    {
        $this->alice = $this->addUser('alice');
        $this->bob = $this->addUser('bob');
        $this->carol = $this->addUser('carol');
        $schemaBefore = $this->schemaSignature();

        $this->asAlice();
        $ruleset = $this->ok('cardRuleset.create', ['manifest' => SkirmishManifest::data()]);
        self::assertSame('skirmish', $ruleset['code']);
        $rulesetRows = $this->gateway()->open(CardRulesetTable::class)->records()->getList(
            ListQuery::fromOptions(['limit' => 10]),
        )->rows();
        self::assertCount(1, $rulesetRows);
        self::assertSame('skirmish', $rulesetRows[0]['code']);

        $set = $this->ok('cardSet.create', ['ruleset' => 'skirmish', 'name' => 'Налётный набор']);
        $setId = $set['id'];
        $fileId = $this->seedFile($this->alice);
        $masterId = $this->ok('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['vanguard'],
            'name' => 'Мастер осады',
            'fields' => new JsonObject([
                'power' => 3,
                'motto' => 'Вперёд',
                'traits' => ['отважный'],
                'veteran' => false,
                'emblem' => $fileId,
                'lore' => '<p>Осадный</p>',
            ]),
            'imageId' => null,
        ])['id'];
        $infantryId = $this->ok('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['vanguard'],
            'name' => 'Пехотинец',
            'fields' => new JsonObject([
                'power' => 2,
                'motto' => 'Строй',
                'traits' => ['стойкий'],
                'veteran' => false,
                'lore' => '<p>Строй</p>',
            ]),
            'imageId' => null,
        ])['id'];
        $mechanicId = $this->ok('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['engineer'],
            'name' => 'Механик',
            'fields' => new JsonObject([
                'wit' => 4,
                'device' => 'Ремонт',
                'traits' => ['смекалистый'],
                'lore' => '<p>Ремонт</p>',
            ]),
            'imageId' => null,
        ])['id'];
        $bannerId = $this->ok('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Знамя',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ])['id'];

        $created = $this->ok('cardTable.create', [
            'ruleset' => 'skirmish',
            'mode' => 'raid',
            'name' => 'Налётный стол',
            'seats' => [new JsonObject([]), ['reservedUserId' => $this->bob]],
        ]);
        $this->tableId = $created['table']['id'];
        $this->activeTableId = $this->tableId;
        $this->chatId = $created['table']['chatId'];
        $this->activeChatId = $this->chatId;
        $this->version = 1;
        $seatAlice = $created['seats'][0]['id'];
        $seatBob = $created['seats'][1]['id'];
        self::assertSame('preparing', $created['table']['status']);
        self::assertSame(1, $created['table']['version']);
        self::assertSame($this->chatId, $created['table']['chatId']);
        self::assertSame('host', $created['access']);
        self::assertSame(1, $this->deliveryCount());
        self::assertSame(1, $this->chatMessageCount());
        $this->assertLastMessage($this->alice, 'Создаёт стол «Налётный стол»');
        $chats = $this->chats();
        self::assertSame('card_table', $chats->getById($this->chatId)->getType());
        self::assertSame('Налётный стол', $chats->getById($this->chatId)->getName());
        self::assertSame([$this->alice], $chats->getMemberIds($this->chatId));

        $this->asBob();
        $reserved = $this->getCurrentDetail();
        self::assertSame('reserved', $reserved['access']);
        self::assertNull($reserved['table']['chatId']);
        self::assertNotContains($this->bob, $chats->getMemberIds($this->chatId));
        $joined = $this->mutate('cardTable.join', [
            'id' => $this->tableId,
            'seatId' => $seatBob,
        ], $this->version);
        $this->version = $joined['table']['version'];
        self::assertSame('seat', $joined['access']);
        $this->assertLastMessage($this->bob, 'Занимает стул 2');

        $this->asAlice();
        $setup = $this->mutate('cardTable.setTableSetup', [
            'id' => $this->tableId,
            'zones' => [[
                'zoneCode' => 'pool',
                'definitionIds' => [$masterId, $infantryId, $mechanicId, $bannerId],
            ]],
        ], $this->version);
        $this->version = $setup['table']['version'];
        self::assertSame('preparing', $setup['table']['status']);
        $this->assertLastMessage($this->alice, 'Меняет стартовые карты стола');

        $this->asBob();
        $this->failAction('cardTable.setTableSetup', [
            'id' => $this->tableId,
            'zones' => [['zoneCode' => 'pool', 'definitionIds' => []]],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asAlice();
        $started = $this->mutate('cardTable.start', ['id' => $this->tableId], $this->version);
        $this->version = $started['table']['version'];
        self::assertSame('running', $started['table']['status']);
        self::assertNull($started['setup']);
        self::assertSame($seatAlice, $started['table']['turnSeatId']);
        self::assertSame(['pool', 'line'], array_column($started['zones'], 'code'));
        $zones = $this->zonesByKey($started);
        self::assertSame(4, $zones['|pool']['count']);
        self::assertFalse($zones['|pool']['hidden']);
        self::assertSame(0, $zones['|line']['count']);
        self::assertSame(
            [$masterId, $infantryId, $mechanicId, $bannerId],
            array_column($zones['|pool']['cards'], 'definitionId'),
        );
        foreach ($zones['|pool']['cards'] as $card) {
            self::assertTrue($card['faceUp']);
            self::assertNull($card['ownerSeatId']);
            self::assertNull($card['controllerSeatId']);
            self::assertFalse($card['hidden']);
            self::assertNotNull($card['definition']);
        }
        foreach ($started['seats'] as $seat) {
            self::assertNull($seat['deckId']);
            self::assertSame(0, $seat['handCount']);
        }
        self::assertCount(2, $started['zones']);
        $this->assertLastMessage($this->alice, 'Запускает стол');

        $this->asBob();
        $bobView = $this->getCurrentDetail();
        self::assertSame(4, $this->zonesByKey($bobView)['|pool']['count']);
        foreach ($this->zonesByKey($bobView)['|pool']['cards'] as $card) {
            self::assertFalse($card['hidden']);
            self::assertNotNull($card['definitionId']);
        }
        $poolCardId = $this->zonesByKey($bobView)['|pool']['cards'][0]['id'];
        $this->asCarol();
        $this->failAction('cardTable.rotateCard', [
            'id' => $this->tableId,
            'cardId' => $poolCardId,
            'rotated' => true,
            'expectedVersion' => $this->version,
        ], 'CARD_NOT_FOUND');
        $this->failAction('cardTable.setRound', [
            'id' => $this->tableId,
            'round' => 1,
            'expectedVersion' => $this->version,
        ], 'CARD_NOT_FOUND');
        $this->asGuest();
        $this->failAction('cardTable.rotateCard', [
            'id' => $this->tableId,
            'cardId' => $poolCardId,
            'rotated' => true,
            'expectedVersion' => $this->version,
        ], 'AUTH_REQUIRED');
        $this->failAction('cardTable.setRound', [
            'id' => $this->tableId,
            'round' => 1,
            'expectedVersion' => $this->version,
        ], 'AUTH_REQUIRED');

        $this->asAlice();
        $finished = $this->mutate('cardTable.finish', ['id' => $this->tableId], $this->version);
        $this->version = $finished['table']['version'];
        self::assertSame('finished', $finished['table']['status']);
        $this->assertLastMessage($this->alice, 'Завершает стол');
        $members = $chats->getMemberIds($this->chatId);
        sort($members);
        $expectedMembers = [$this->alice, $this->bob];
        sort($expectedMembers);
        self::assertSame($expectedMembers, $members);

        $this->asCarol();
        $this->failAction('cardTable.get', ['id' => $this->tableId], 'CARD_NOT_FOUND');
        $carolPage = $this->ok('cardTable.findPage', ['includeFinished' => true]);
        self::assertNotContains($this->tableId, array_column($carolPage['items'], 'id'));
        $this->asGuest();
        $this->failAction('cardTable.get', ['id' => $this->tableId], 'AUTH_REQUIRED');
        $this->failAction('cardTable.findPage', null, 'AUTH_REQUIRED');

        $this->asBob();
        $this->failAction('cardTable.untapMine', [
            'id' => $this->tableId,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'status');

        $this->asAlice();
        $archive = $this->getCurrentDetail();
        self::assertSame('finished', $archive['table']['status']);
        self::assertSame(4, $this->zonesByKey($archive)['|pool']['count']);
        foreach ($archive['seats'] as $seat) {
            self::assertNull($seat['deckId']);
            self::assertSame(0, $seat['handCount']);
        }

        self::assertSame($schemaBefore, $this->schemaSignature());
    }

    /**
     * Манифест, правила, наборы, карты, картинки и деки skirmish.
     *
     * @return void
     */
    private function createCampaignContent(): void
    {
        $this->storage = new FakeFileStorage();
        $validator = new RuleSetManifestValidator();
        $manifest = $validator->validateManifest(SkirmishManifest::data());
        self::assertSame('skirmish', $manifest->getCode());
        self::assertCount(2, $manifest->getModes());
        self::assertCount(2, $manifest->getTypes());
        self::assertCount(4, $manifest->getTokenTypes());

        $adminPayloads = [
            'cardRuleset.getList' => null,
            'cardRuleset.get' => ['id' => 1],
            'cardRuleset.create' => ['manifest' => SkirmishManifest::data()],
            'cardGuide.create' => ['ruleset' => 'skirmish', 'title' => 'Т', 'html' => '<p>x</p>'],
            'cardSet.create' => ['ruleset' => 'skirmish', 'name' => 'X'],
            'cardDeck.create' => ['ruleset' => 'skirmish', 'mode' => 'campaign', 'name' => 'X'],
            'cardTable.create' => [
                'ruleset' => 'skirmish',
                'mode' => 'campaign',
                'name' => 'X',
                'seats' => [new JsonObject([]), new JsonObject([])],
            ],
        ];
        $this->asGuest();
        foreach ($adminPayloads as $action => $payload) {
            $this->failAction($action, $payload, 'AUTH_REQUIRED');
        }
        $this->asBob();
        foreach ($adminPayloads as $action => $payload) {
            $this->failAction($action, $payload, 'AUTH_DENIED');
        }

        $this->asAlice();
        $created = $this->ok('cardRuleset.create', ['manifest' => SkirmishManifest::data()]);
        self::assertSame('skirmish', $created['code']);
        self::assertTrue($created['active']);
        self::assertSame(['id', 'code', 'active', 'manifest'], array_keys($created));
        self::assertCount(2, $created['manifest']['modes']);
        $this->ids['ruleset'] = $created['id'];
        $this->failAction('cardRuleset.create', ['manifest' => SkirmishManifest::data()], 'CARD_INVALID');

        $list = $this->ok('cardRuleset.getList', null);
        self::assertContains('skirmish', array_column($list, 'code'));
        $record = $this->ok('cardRuleset.get', ['id' => $this->ids['ruleset']]);
        self::assertSame(['campaign', 'raid'], array_column($record['manifest']['modes'], 'code'));
        foreach ($record['manifest']['types'] as $type) {
            foreach ($type['fields'] as $field) {
                self::assertTrue($field['active']);
            }
        }
        foreach ($record['manifest']['tokenTypes'] as $tokenType) {
            self::assertTrue($tokenType['active']);
        }

        $this->asGuest();
        $publicRulesets = $this->ok('card.getRulesets', null);
        self::assertContains('skirmish', array_column($publicRulesets, 'code'));
        $byCode = $this->ok('card.getRulesetByCode', ['code' => 'skirmish']);
        self::assertSame('skirmish', $byCode['manifest']['code']);
        self::assertSame('Сшибка (TCG-подобная)', $byCode['manifest']['title']);
        foreach ($byCode['manifest']['types'] as $type) {
            foreach ($type['fields'] as $field) {
                self::assertTrue($field['active']);
            }
        }
        foreach ($byCode['manifest']['tokenTypes'] as $tokenType) {
            self::assertTrue($tokenType['active']);
        }

        $this->asAlice();
        $firstGuide = $this->ok('cardGuide.create', [
            'ruleset' => 'skirmish',
            'title' => 'Основы',
            'html' => '<p>Основы игры</p>',
        ]);
        self::assertSame(1, $firstGuide['position']);
        self::assertSame('<p>Основы игры</p>', $firstGuide['html']);
        $this->ids['guide1'] = $firstGuide['id'];
        $guideLink = '/cards/rules?ruleset=skirmish#section-' . $firstGuide['id'];
        $secondGuide = $this->ok('cardGuide.create', [
            'ruleset' => 'skirmish',
            'title' => 'Ход',
            'html' => '<p><a href="' . $guideLink . '">Ход</a></p><script>bad()</script>'
                . '<p onclick="x()">Текст</p>',
        ]);
        self::assertSame(2, $secondGuide['position']);
        self::assertStringContainsString('href="' . $guideLink . '"', $secondGuide['html']);
        self::assertStringContainsString('Текст', $secondGuide['html']);
        self::assertStringNotContainsString('<script', $secondGuide['html']);
        self::assertStringNotContainsString('bad()', $secondGuide['html']);
        self::assertStringNotContainsString('onclick', $secondGuide['html']);
        $this->ids['guide2'] = $secondGuide['id'];
        self::assertNull($this->ok('cardGuide.reorder', [
            'ruleset' => 'skirmish',
            'ids' => [$secondGuide['id'], $firstGuide['id']],
        ]));
        $adminList = $this->ok('cardGuide.adminList', ['ruleset' => 'skirmish']);
        self::assertSame([$secondGuide['id'], $firstGuide['id']], array_column($adminList, 'id'));
        self::assertSame([1, 2], array_column($adminList, 'position'));

        $this->asGuest();
        $publicGuides = $this->ok('cardGuide.list', ['ruleset' => 'skirmish']);
        self::assertSame([$secondGuide['id'], $firstGuide['id']], array_column($publicGuides, 'id'));
        self::assertSame([1, 2], array_column($publicGuides, 'position'));
        $this->asAlice();
        $this->ok('cardGuide.setActive', ['id' => $firstGuide['id'], 'active' => false]);
        $this->asGuest();
        $activeGuides = $this->ok('cardGuide.list', ['ruleset' => 'skirmish']);
        self::assertCount(1, $activeGuides);
        self::assertSame($secondGuide['id'], $activeGuides[0]['id']);

        $this->asAlice();
        $setA = $this->ok('cardSet.create', ['ruleset' => 'skirmish', 'name' => 'Сшибка: Основной']);
        $setB = $this->ok('cardSet.create', ['ruleset' => 'skirmish', 'name' => 'Сшибка: Дополнение']);
        $this->ids['setA'] = $setA['id'];
        $this->ids['setB'] = $setB['id'];
        $file1 = $this->seedImageFile($this->alice, $this->storage, 'abcdef');
        $file2 = $this->seedImageFile($this->alice, $this->storage, 'abcdef');
        $freeFile = $this->seedImageFile($this->alice, $this->storage, 'abcdef');
        $this->ids['file1'] = $file1;
        $this->ids['file2'] = $file2;

        $masterFields = [
            'power' => 3,
            'wit' => 2,
            'motto' => 'Вперёд',
            'device' => 'Таран',
            'traits' => ['отважный', 'механизм'],
            'veteran' => true,
            'emblem' => $file1,
            'lore' => '<p>Осадный <a href="#section-1">отряд</a><script>x</script></p>',
        ];
        $master = $this->ok('card.create', [
            'setId' => $setA['id'],
            'form' => 'typed',
            'types' => ['vanguard', 'engineer'],
            'name' => 'Мастер осады',
            'fields' => new JsonObject($masterFields),
            'imageId' => null,
        ]);
        $this->ids['master'] = $master['id'];
        self::assertSame($file1, $master['files']['emblem']['id']);
        self::assertArrayNotHasKey('storagePath', $master['files']['emblem']);
        self::assertStringContainsString('<a href="#section-1">отряд</a>', $master['fields']['lore']);
        self::assertStringNotContainsString('<script', $master['fields']['lore']);
        self::assertStringNotContainsString('>x<', $master['fields']['lore']);
        self::assertSame(['отважный', 'механизм'], $master['fields']['traits']);
        self::assertSame(['vanguard', 'engineer'], $master['types']);
        self::assertSame(3, $master['fields']['power']);
        self::assertSame(2, $master['fields']['wit']);

        $merged = $this->cardManifests()->resolveTypes('skirmish', ['vanguard', 'engineer']);
        $fieldCodes = array_map(static fn ($field): string => $field->getCode(), $merged->getFields());
        self::assertSame(
            ['power', 'motto', 'traits', 'veteran', 'emblem', 'lore', 'wit', 'device'],
            $fieldCodes,
        );
        self::assertSame($fieldCodes, array_values(array_unique($fieldCodes)));
        $fieldsByCode = [];
        foreach ($merged->getFields() as $field) {
            $fieldsByCode[$field->getCode()] = $field;
        }
        self::assertSame('tags', $fieldsByCode['traits']->getType()->value);
        self::assertSame('Признаки', $fieldsByCode['traits']->getTitle());
        self::assertSame('html', $fieldsByCode['lore']->getType()->value);
        self::assertSame('Текст', $fieldsByCode['lore']->getTitle());
        self::assertTrue($fieldsByCode['lore']->isRequired());
        self::assertTrue($fieldsByCode['power']->isRequired());
        self::assertTrue($fieldsByCode['wit']->isRequired());
        self::assertSame([
            ['slot' => 'headerRight', 'fields' => ['motto']],
            ['slot' => 'art', 'fields' => ['emblem']],
            ['slot' => 'typeLine', 'fields' => ['traits', 'veteran']],
            ['slot' => 'body', 'fields' => ['lore']],
            ['slot' => 'corner', 'fields' => ['power', 'wit']],
            ['slot' => 'footer', 'fields' => ['device']],
        ], array_map(static fn ($slot): array => $slot->toArray(), $merged->getSlots()));

        $updated = $this->ok('card.update', [
            'id' => $master['id'],
            'form' => 'typed',
            'types' => ['vanguard', 'engineer'],
            'name' => 'Мастер осады',
            'fields' => new JsonObject($masterFields),
            'imageId' => null,
        ]);
        self::assertSame($file1, $updated['files']['emblem']['id']);
        self::assertStringNotContainsString('<script', $updated['fields']['lore']);

        $this->ids['infantry'] = $this->ok('card.create', [
            'setId' => $setA['id'],
            'form' => 'typed',
            'types' => ['vanguard'],
            'name' => 'Пехотинец',
            'fields' => new JsonObject([
                'power' => 2,
                'motto' => 'Строй',
                'traits' => ['стойкий'],
                'veteran' => false,
                'lore' => '<p>Строй</p>',
            ]),
            'imageId' => null,
        ])['id'];
        $banner = $this->ok('card.create', [
            'setId' => $setA['id'],
            'form' => 'image',
            'types' => [],
            'name' => 'Знамя',
            'fields' => new JsonObject([]),
            'imageId' => $file2,
        ]);
        $this->ids['banner'] = $banner['id'];
        self::assertSame(['id', 'setId', 'ruleset', 'form', 'types', 'name', 'fields', 'imageId', 'imageDisplay', 'startingCards', 'startingCounters', 'requiredCards', 'deckable', 'active', 'createdAt', 'updatedAt', 'image', 'files'], array_keys($banner));
        self::assertSame($file2, $banner['image']['id']);
        self::assertArrayNotHasKey('storagePath', $banner['image']);
        self::assertSame([], $banner['types']);
        self::assertSame([], $banner['fields']);
        $this->ids['mechanic'] = $this->ok('card.create', [
            'setId' => $setB['id'],
            'form' => 'typed',
            'types' => ['engineer'],
            'name' => 'Механик',
            'fields' => new JsonObject([
                'wit' => 4,
                'device' => 'Ремонт',
                'traits' => ['смекалистый'],
                'lore' => '<p>Ремонт</p>',
            ]),
            'imageId' => null,
        ])['id'];

        $this->asGuest();
        $setsPage = $this->ok('cardSet.findPage', null);
        self::assertSame(2, $setsPage['total']);
        $setView = $this->ok('cardSet.get', ['setId' => $setA['id']]);
        self::assertSame('Сшибка: Основной', $setView['name']);
        self::assertTrue($setView['active']);
        $cardsPage = $this->ok('card.findPage', ['ruleset' => 'skirmish']);
        self::assertSame(4, $cardsPage['total']);
        $imagePage = $this->ok('card.findPage', ['form' => 'image', 'ruleset' => 'skirmish']);
        self::assertSame(1, $imagePage['total']);
        $publicCard = $this->ok('card.get', ['id' => $master['id']]);
        self::assertStringContainsString('<a href="#section-1">отряд</a>', $publicCard['fields']['lore']);
        self::assertStringNotContainsString('<script', $publicCard['fields']['lore']);
        self::assertSame($file1, $publicCard['files']['emblem']['id']);
        self::assertStringNotContainsString('storagePath', json_encode($publicCard) ?: '');
        $capture1 = new ByteCapture();
        $this->publicImages($this->storage, $capture1)->emitImage($file1, null);
        self::assertSame(200, $capture1->statusCode);
        self::assertSame('abcdef', $capture1->body);
        $capture2 = new ByteCapture();
        $this->publicImages($this->storage, $capture2)->emitImage($file2, null);
        self::assertSame(200, $capture2->statusCode);
        $captureFree = new ByteCapture();
        $this->publicImages($this->storage, $captureFree)->emitImage($freeFile, null);
        self::assertSame(404, $captureFree->statusCode);

        $this->asAlice();
        $deckCampaign = $this->ok('cardDeck.create', ['ruleset' => 'skirmish', 'mode' => 'campaign', 'name' => 'Поход']);
        $deckRaid = $this->ok('cardDeck.create', ['ruleset' => 'skirmish', 'mode' => 'raid', 'name' => 'Налёт']);
        $this->ids['deckCampaign'] = $deckCampaign['id'];
        $this->ids['deckRaid'] = $deckRaid['id'];
        $detail = $this->ok('cardDeck.updateEntries', [
            'id' => $deckCampaign['id'],
            'entries' => [
                ['definitionId' => $this->ids['master'], 'count' => 2],
                ['definitionId' => $this->ids['infantry'], 'count' => 3],
                ['definitionId' => $this->ids['mechanic'], 'count' => 1],
                ['definitionId' => $this->ids['banner'], 'count' => 1],
            ],
        ]);
        self::assertSame(['deck', 'entries'], array_keys($detail));
        self::assertCount(4, $detail['entries']);
        self::assertSame(7, array_sum(array_column($detail['entries'], 'count')));
        $setNames = [];
        foreach ($detail['entries'] as $entry) {
            $setNames[$entry['definitionId']] = $entry['setName'];
            self::assertTrue($entry['setActive']);
        }
        self::assertSame('Сшибка: Основной', $setNames[$this->ids['master']]);
        self::assertSame('Сшибка: Основной', $setNames[$this->ids['infantry']]);
        self::assertSame('Сшибка: Дополнение', $setNames[$this->ids['mechanic']]);
        self::assertSame('Сшибка: Основной', $setNames[$this->ids['banner']]);
        $raidDetail = $this->ok('cardDeck.get', ['id' => $deckRaid['id']]);
        self::assertSame([], $raidDetail['entries']);
        self::assertSame('raid', $raidDetail['deck']['mode']);

        $this->asGuest();
        $deckPage = $this->ok('cardDeck.findPage', null);
        self::assertSame(2, $deckPage['total']);
        self::assertContains('Поход', array_column($deckPage['items'], 'name'));
        self::assertContains('Налёт', array_column($deckPage['items'], 'name'));
        $guestDeck = $this->ok('cardDeck.get', ['id' => $deckCampaign['id']]);
        self::assertSame(7, array_sum(array_column($guestDeck['entries'], 'count')));
    }

    /**
     * Создание стола campaign, входы/выходы, резервы, деки, TableSetup и старт.
     *
     * @return void
     */
    private function createCampaignTableAndStart(): void
    {
        $this->asAlice();
        $created = $this->ok('cardTable.create', [
            'ruleset' => 'skirmish',
            'mode' => 'campaign',
            'name' => 'Стол сшибки',
            'seats' => [new JsonObject([]), ['reservedUserId' => $this->bob], new JsonObject([])],
        ]);
        self::assertSame(
            ['table', 'manifest', 'seats', 'setup', 'mySeatId', 'access', 'zones', 'links', 'offers'],
            array_keys($created),
        );
        $this->tableId = $created['table']['id'];
        $this->activeTableId = $this->tableId;
        $this->chatId = $created['table']['chatId'];
        $this->activeChatId = $this->chatId;
        $this->version = 1;
        $this->ids['seatAlice'] = $created['seats'][0]['id'];
        $this->ids['seatBob'] = $created['seats'][1]['id'];
        $this->ids['seatCarol'] = $created['seats'][2]['id'];
        self::assertSame('skirmish', $created['table']['ruleset']);
        self::assertSame('campaign', $created['table']['mode']);
        self::assertSame('preparing', $created['table']['status']);
        self::assertSame(1, $created['table']['version']);
        self::assertIsInt($created['table']['chatId']);
        self::assertSame('host', $created['access']);
        self::assertSame('skirmish', $created['manifest']['code']);
        self::assertCount(3, $created['seats']);
        self::assertSame($this->alice, $created['seats'][0]['userId']);
        self::assertTrue($created['seats'][0]['isHost']);
        self::assertSame($this->bob, $created['seats'][1]['reservedUserId']);
        self::assertNull($created['seats'][2]['reservedUserId']);
        self::assertCount(3, $created['setup']['seats']);
        self::assertSame(1, $this->deliveryCount());
        self::assertSame(1, $this->chatMessageCount());
        $this->assertLastMessage($this->alice, 'Создаёт стол «Стол сшибки»');
        $chats = $this->chats();
        self::assertSame('card_table', $chats->getById($this->chatId)->getType());
        self::assertSame('Стол сшибки', $chats->getById($this->chatId)->getName());
        self::assertSame([$this->alice], $chats->getMemberIds($this->chatId));

        $this->asBob();
        $bobPage = $this->ok('cardTable.findPage', null);
        self::assertSame(1, $bobPage['total']);
        self::assertSame('reserved', $bobPage['items'][0]['relation']);
        $bobGet = $this->getCurrentDetail();
        self::assertSame('reserved', $bobGet['access']);
        self::assertNull($bobGet['table']['chatId']);
        self::assertNull($bobGet['mySeatId']);
        self::assertNotNull($bobGet['setup']);
        self::assertNotContains($this->bob, $chats->getMemberIds($this->chatId));

        $this->asCarol();
        $open = $this->getCurrentDetail();
        self::assertSame('open', $open['access']);
        self::assertNull($open['setup']);
        self::assertNull($open['mySeatId']);
        self::assertSame([], $open['zones']);
        $this->asGuest();
        $this->failAction('cardTable.findPage', null, 'AUTH_REQUIRED');
        $this->failAction('cardTable.get', ['id' => $this->tableId], 'AUTH_REQUIRED');

        $this->asBob();
        $joined = $this->mutate('cardTable.join', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatBob'],
        ], $this->version);
        $this->version = $joined['table']['version'];
        self::assertSame('seat', $joined['access']);
        self::assertSame($this->ids['seatBob'], $joined['mySeatId']);
        self::assertSame($this->chatId, $joined['table']['chatId']);
        self::assertContains($this->bob, $chats->getMemberIds($this->chatId));
        $this->assertLastMessage($this->bob, 'Занимает стул 2');

        $this->asCarol();
        $carolJoin = $this->mutate('cardTable.join', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatCarol'],
        ], $this->version);
        $this->version = $carolJoin['table']['version'];
        self::assertSame('seat', $carolJoin['access']);
        self::assertContains($this->carol, $chats->getMemberIds($this->chatId));
        $this->assertLastMessage($this->carol, 'Занимает стул 3');

        $left = $this->mutate('cardTable.leave', ['id' => $this->tableId], $this->version);
        $this->version = $left['table']['version'];
        self::assertSame('open', $left['access']);
        self::assertNull($left['table']['chatId']);
        self::assertNotContains($this->carol, $chats->getMemberIds($this->chatId));
        self::assertNull($left['seats'][2]['userId']);
        self::assertNull($left['seats'][2]['reservedUserId']);
        $this->assertLastMessage($this->carol, 'Освобождает стул 3');

        $this->asBob();
        $this->failAction('cardTable.setReservation', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatCarol'],
            'reservedUserId' => $this->carol,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.addSeat', [
            'id' => $this->tableId,
            'position' => 4,
            'reservedUserId' => null,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.removeSeat', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatCarol'],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asAlice();
        $reserved = $this->mutate('cardTable.setReservation', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatCarol'],
            'reservedUserId' => $this->carol,
        ], $this->version);
        $this->version = $reserved['table']['version'];
        self::assertSame($this->carol, $reserved['seats'][2]['reservedUserId']);
        self::assertNotContains($this->carol, $chats->getMemberIds($this->chatId));
        $cleared = $this->mutate('cardTable.setReservation', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatCarol'],
            'reservedUserId' => null,
        ], $this->version);
        $this->version = $cleared['table']['version'];
        self::assertNull($cleared['seats'][2]['reservedUserId']);
        self::assertNotContains($this->carol, $chats->getMemberIds($this->chatId));

        $this->asBob();
        $this->failAction('cardTable.start', [
            'id' => $this->tableId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asAlice();
        $otherManifest = SkirmishManifest::data();
        $otherManifest['code'] = 'other';
        $otherManifest['title'] = 'Другая система';
        $this->ok('cardRuleset.create', ['manifest' => $otherManifest]);
        $deckOther = $this->ok('cardDeck.create', [
            'ruleset' => 'other',
            'mode' => 'campaign',
            'name' => 'Чужая дека',
        ]);
        $this->ids['deckOther'] = $deckOther['id'];

        $this->asBob();
        $bobDeck = $this->mutate('cardTable.setSeatDeck', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatBob'],
            'deckId' => $this->ids['deckCampaign'],
        ], $this->version);
        $this->version = $bobDeck['table']['version'];
        self::assertSame($this->ids['deckCampaign'], $bobDeck['seats'][1]['deckId']);
        $this->assertLastMessage($this->bob, 'Выбирает деку для стула 2');

        $this->asAlice();
        $aliceDeck = $this->mutate('cardTable.setSeatDeck', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'deckId' => $this->ids['deckCampaign'],
        ], $this->version);
        $this->version = $aliceDeck['table']['version'];
        self::assertSame($this->ids['deckCampaign'], $aliceDeck['seats'][0]['deckId']);
        $this->assertLastMessage($this->alice, 'Выбирает деку для стула 1');

        $this->failAction('cardTable.setSeatDeck', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'deckId' => $this->ids['deckRaid'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'deckId');
        $this->failAction('cardTable.setSeatDeck', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'deckId' => $this->ids['deckOther'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'deckId');
        $this->failAction('cardTable.setSeatDeck', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatBob'],
            'deckId' => $this->ids['deckCampaign'],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->failAction('cardTable.setSeatSetup', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'zones' => [[
                'zoneCode' => 'champion',
                'definitionIds' => [$this->ids['master'], $this->ids['infantry']],
            ]],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'zones.0.definitionIds');
        $this->asBob();
        $this->failAction('cardTable.setSeatSetup', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'zones' => [['zoneCode' => 'champion', 'definitionIds' => [$this->ids['master']]]],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asAlice();
        $aliceSetup = $this->mutate('cardTable.setSeatSetup', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatAlice'],
            'zones' => [
                ['zoneCode' => 'champion', 'definitionIds' => [$this->ids['master']]],
                ['zoneCode' => 'staging', 'definitionIds' => [$this->ids['infantry'], $this->ids['mechanic']]],
            ],
        ], $this->version);
        $this->version = $aliceSetup['table']['version'];
        $this->assertLastMessage($this->alice, 'Меняет стартовые карты стула 1');

        $this->asBob();
        $bobSetup = $this->mutate('cardTable.setSeatSetup', [
            'id' => $this->tableId,
            'seatId' => $this->ids['seatBob'],
            'zones' => [
                ['zoneCode' => 'champion', 'definitionIds' => [$this->ids['infantry']]],
                ['zoneCode' => 'staging', 'definitionIds' => [$this->ids['master'], $this->ids['banner']]],
            ],
        ], $this->version);
        $this->version = $bobSetup['table']['version'];
        $this->assertLastMessage($this->bob, 'Меняет стартовые карты стула 2');

        $this->failAction('cardTable.setTableSetup', [
            'id' => $this->tableId,
            'zones' => [
                ['zoneCode' => 'shared_deck', 'definitionIds' => [$this->ids['master'], $this->ids['infantry']]],
                ['zoneCode' => 'reserve', 'definitionIds' => [$this->ids['banner']]],
            ],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asAlice();
        $tableSetup = $this->mutate('cardTable.setTableSetup', [
            'id' => $this->tableId,
            'zones' => [
                ['zoneCode' => 'shared_deck', 'definitionIds' => [$this->ids['master'], $this->ids['infantry']]],
                ['zoneCode' => 'reserve', 'definitionIds' => [$this->ids['banner']]],
            ],
        ], $this->version);
        $this->version = $tableSetup['table']['version'];
        $this->assertLastMessage($this->alice, 'Меняет стартовые карты стола');

        $started = $this->mutate('cardTable.start', ['id' => $this->tableId], $this->version);
        $this->version = $started['table']['version'];
        self::assertSame('running', $started['table']['status']);
        self::assertNull($started['setup']);
        self::assertSame($this->ids['seatAlice'], $started['table']['turnSeatId']);
        self::assertSame('skirmish', $started['manifest']['code']);
        $this->assertLastMessage($this->alice, 'Запускает стол');

        $expectedCodes = [
            'squad', 'squad', 'deck', 'deck', 'discard', 'discard', 'banished', 'banished',
            'champion', 'champion', 'staging', 'staging', 'shared_deck', 'field',
            'common_grave', 'common_exile', 'reserve', 'stack',
        ];
        self::assertSame($expectedCodes, array_column($started['zones'], 'code'));
        $zones = $this->zonesByKey($started);
        foreach ($started['zones'] as $zone) {
            self::assertNotSame($this->ids['seatCarol'], $zone['seatId']);
            self::assertNotContains($zone['code'], ['hero', 'talents']);
        }
        $seatA = $this->ids['seatAlice'];
        $seatB = $this->ids['seatBob'];
        foreach ([$seatA, $seatB] as $seatId) {
            $deck = $zones[$seatId . '|deck'];
            $squad = $zones[$seatId . '|squad'];
            self::assertSame(5, $deck['count']);
            self::assertSame(2, $squad['count']);
            if (!$deck['hidden']) {
                self::assertSame([0, 1, 2, 3, 4], array_column($deck['cards'], 'position'));
                self::assertSame([0, 1], array_column($squad['cards'], 'position'));
                foreach (array_merge($deck['cards'], $squad['cards']) as $card) {
                    self::assertFalse($card['faceUp']);
                    self::assertSame($seatId, $card['ownerSeatId']);
                    self::assertSame($seatId, $card['controllerSeatId']);
                }
            }
            self::assertSame(0, $zones[$seatId . '|discard']['count']);
            self::assertSame(0, $zones[$seatId . '|banished']['count']);
        }
        self::assertSame($this->ids['master'], $zones[$seatA . '|champion']['cards'][0]['definitionId']);
        self::assertTrue($zones[$seatA . '|champion']['cards'][0]['faceUp']);
        self::assertSame($this->ids['infantry'], $zones[$seatB . '|champion']['cards'][0]['definitionId']);
        self::assertSame(
            [$this->ids['infantry'], $this->ids['mechanic']],
            array_column($zones[$seatA . '|staging']['cards'], 'definitionId'),
        );
        self::assertSame(
            [$this->ids['master'], $this->ids['banner']],
            array_column($zones[$seatB . '|staging']['cards'], 'definitionId'),
        );
        self::assertSame(2, $zones['|shared_deck']['count']);
        self::assertSame(1, $zones['|reserve']['count']);
        self::assertSame($this->ids['banner'], $zones['|reserve']['cards'][0]['definitionId']);
        self::assertTrue($zones['|reserve']['cards'][0]['faceUp']);
        self::assertNull($zones['|reserve']['cards'][0]['ownerSeatId']);
        self::assertNull($zones['|reserve']['cards'][0]['controllerSeatId']);
        foreach (['field', 'common_grave', 'common_exile', 'stack'] as $code) {
            self::assertSame(0, $zones['|' . $code]['count'], $code);
        }
        foreach ($zones['|shared_deck']['cards'] as $card) {
            self::assertFalse($card['faceUp']);
            self::assertNull($card['ownerSeatId']);
            self::assertNull($card['controllerSeatId']);
            self::assertTrue($card['hidden']);
            self::assertNull($card['definitionId']);
        }
        self::assertSame($this->ids['deckCampaign'], $started['seats'][0]['deckId']);
        self::assertSame($this->ids['deckCampaign'], $started['seats'][1]['deckId']);
        self::assertNull($started['seats'][2]['deckId']);
        self::assertSame(2, $started['seats'][0]['handCount']);
        self::assertSame(2, $started['seats'][1]['handCount']);
        self::assertSame(0, $started['seats'][2]['handCount']);

        $this->assertDeckMultiset($started, true);
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        $this->assertDeckMultiset($bobView, false);
        $bobZones = $this->zonesByKey($bobView);
        self::assertTrue($bobZones[$seatA . '|deck']['hidden']);
        self::assertSame([], $bobZones[$seatA . '|deck']['cards']);
        self::assertFalse($bobZones[$seatB . '|deck']['hidden']);
        self::assertSame([0, 1, 2, 3, 4], array_column($bobZones[$seatB . '|deck']['cards'], 'position'));
        self::assertSame([0, 1], array_column($bobZones[$seatB . '|squad']['cards'], 'position'));
        foreach (array_merge(
            $bobZones[$seatB . '|deck']['cards'],
            $bobZones[$seatB . '|squad']['cards'],
        ) as $card) {
            self::assertFalse($card['faceUp']);
            self::assertSame($seatB, $card['ownerSeatId']);
            self::assertSame($seatB, $card['controllerSeatId']);
        }
    }

    /**
     * Базовые команды: добор/шафл/зоны/рубашки/передача/раздача, счётчики, оверрайды и связи.
     *
     * @return void
     */
    private function runCampaignPlay(): void
    {
        $tableId = $this->tableId;
        $seatA = $this->ids['seatAlice'];
        $seatB = $this->ids['seatBob'];

        // Конфликт версии не меняет состояние/outbox/журнал.
        $this->asBob();
        $view = $this->getCurrentDetail();
        $zones = $this->zonesByKey($view);
        $reserveId = $zones['|reserve']['id'];
        $reserveCardId = $zones['|reserve']['cards'][0]['id'];
        $this->ids['reserveCard'] = $reserveCardId;
        $masterFieldId = $zones['|field']['id'];
        $this->ids['fieldZone'] = $masterFieldId;
        $envBefore = $this->mutationEnvironmentSnapshot();
        self::assertNotNull($envBefore);
        $conflict = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'rotated' => true,
            'expectedVersion' => $this->version - 1,
        ]);
        self::assertFalse($conflict['success']);
        self::assertSame('CARD_CONFLICT', $conflict['error']['code']);
        self::assertSame($this->version - 1, $conflict['error']['details']['expectedVersion'] ?? null);
        self::assertSame($this->version, $conflict['error']['details']['actualVersion'] ?? null);
        self::assertSame($envBefore, $this->mutationEnvironmentSnapshot());
        $afterConflict = $this->getCurrentDetail();
        self::assertSame($this->version, $afterConflict['table']['version']);
        self::assertFalse($this->cardById($afterConflict, $reserveCardId)['rotated']);
        $this->assertSameMessageCount($envBefore['messages']);

        // moveCard top deck -> common_exile, приватность лица и SSE обоих акторов.
        $bobView = $this->getCurrentDetail();
        $zones = $this->zonesByKey($bobView);
        $bobDeckZone = $zones[$seatB . '|deck'];
        $commonExileId = $zones['|common_exile']['id'];
        $topCardId = $bobDeckZone['cards'][0]['id'];
        $cursorBefore = $this->deliveryCursor($this->bob);
        $moved = $this->mutate('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $topCardId,
            'targetZoneId' => $commonExileId,
            'targetPosition' => 0,
        ], $this->version);
        $this->version = $moved['table']['version'];
        $zonesAfter = $this->zonesByKey($moved);
        self::assertSame(4, $zonesAfter[$seatB . '|deck']['count']);
        self::assertSame([0, 1, 2, 3], array_column($zonesAfter[$seatB . '|deck']['cards'], 'position'));
        self::assertSame(1, $zonesAfter['|common_exile']['count']);
        $movedCard = $this->cardById($moved, $topCardId);
        self::assertFalse($movedCard['faceUp']);
        self::assertFalse($movedCard['hidden']);
        self::assertSame($seatB, $movedCard['controllerSeatId']);
        self::assertSame($seatB, $movedCard['ownerSeatId']);
        self::assertNotNull($movedCard['definition']);
        $this->assertLastMessage($this->bob, 'Перемещает карту');
        $aliceFrame = $this->tailFrame($this->alice, $cursorBefore);
        $bobFrame = $this->tailFrame($this->bob, $cursorBefore);
        $this->assertFrameHasCard($aliceFrame, $topCardId);
        $this->assertFrameHasCard($bobFrame, $topCardId);
        $this->assertFrameKeysOnlyTypeId($aliceFrame);
        $this->assertFrameKeysOnlyTypeId($bobFrame);

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $aliceZones = $this->zonesByKey($aliceView);
        self::assertTrue($aliceZones[$seatB . '|deck']['hidden']);
        self::assertSame([], $aliceZones[$seatB . '|deck']['cards']);
        self::assertSame(4, $aliceZones[$seatB . '|deck']['count']);
        $aliceCard = $this->cardById($aliceView, $topCardId);
        // Изгнание раскрывает карты всем по kind, даже лежащие лицом вниз.
        self::assertFalse($aliceCard['faceUp']);
        self::assertFalse($aliceCard['hidden']);
        self::assertNotNull($aliceCard['definitionId']);
        self::assertNotNull($aliceCard['definition']);
        self::assertSame([], $aliceCard['counters']);
        self::assertSame([], $aliceCard['overrides']);

        $this->asBob();
        $cursorBefore = $this->deliveryCursor($this->bob);
        $flipped = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $topCardId,
            'faceUp' => true,
        ], $this->version);
        $this->version = $flipped['table']['version'];
        $flippedCard = $this->cardById($flipped, $topCardId);
        self::assertTrue($flippedCard['faceUp']);
        self::assertFalse($flippedCard['hidden']);
        self::assertNotNull($flippedCard['definitionId']);
        $flippedName = $flippedCard['definition']['name'];
        $this->assertLastMessage($this->bob, 'Переворачивает карту «' . $flippedName . '» лицом вверх', $topCardId);
        $this->assertFrameHasCard($this->tailFrame($this->alice, $cursorBefore), $topCardId);
        $this->assertFrameHasCard($this->tailFrame($this->bob, $cursorBefore), $topCardId);
        $this->asAlice();
        $aliceFlipped = $this->cardById($this->getCurrentDetail(), $topCardId);
        self::assertTrue($aliceFlipped['faceUp']);
        self::assertFalse($aliceFlipped['hidden']);
        self::assertNotNull($aliceFlipped['definitionId']);

        // moveCard в чужую руку запрещён.
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        $bobSquadId = $this->zonesByKey($bobView)[$seatB . '|squad']['id'];
        $bobSquadCardId = $this->zonesByKey($bobView)[$seatB . '|squad']['cards'][0]['id'];
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $aliceSquadId = $aliceZones[$seatA . '|squad']['id'];
        $this->asBob();
        $this->failAction('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $bobSquadCardId,
            'targetZoneId' => $aliceSquadId,
            'targetPosition' => 0,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        // shuffleDeck своей и общей колоды не меняет мультимножество карт/состояний.
        $beforeView = $this->getCurrentDetail();
        $zonesBefore = $this->zonesByKey($beforeView);
        $deckBeforeSignature = $this->zoneCardSignature($zonesBefore[$seatB . '|deck']);
        $sharedBeforeSignature = $this->zoneCardSignature($zonesBefore['|shared_deck']);
        $shuffled = $this->mutate('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $zonesBefore[$seatB . '|deck']['id'],
        ], $this->version);
        $this->version = $shuffled['table']['version'];
        $deckAfter = $this->zonesByKey($shuffled)[$seatB . '|deck'];
        self::assertSame($deckBeforeSignature, $this->zoneCardSignature($deckAfter));
        self::assertSame(range(0, count($deckAfter['cards']) - 1), array_column($deckAfter['cards'], 'position'));
        $this->assertLastMessage($this->bob, 'Перемешивает колоду');
        $sharedZoneId = $zonesBefore['|shared_deck']['id'];
        $sharedShuffled = $this->mutate('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $sharedZoneId,
        ], $this->version);
        $this->version = $sharedShuffled['table']['version'];
        $sharedAfter = $this->zonesByKey($sharedShuffled)['|shared_deck'];
        self::assertSame($sharedBeforeSignature, $this->zoneCardSignature($sharedAfter));
        self::assertSame(range(0, count($sharedAfter['cards']) - 1), array_column($sharedAfter['cards'], 'position'));
        $this->assertLastMessage($this->bob, 'Перемешивает колоду');

        // drawTop из своей колоды в свою руку и раздельные SSE-кадры по акторам.
        $this->asBob();
        $beforeView = $this->getCurrentDetail();
        $zonesBefore = $this->zonesByKey($beforeView);
        $bobDeckId = $zonesBefore[$seatB . '|deck']['id'];
        $bobSquadId = $zonesBefore[$seatB . '|squad']['id'];
        $deckBefore = $zonesBefore[$seatB . '|deck'];
        $squadBefore = $zonesBefore[$seatB . '|squad'];
        $drawnCardId = $deckBefore['cards'][0]['id'];
        $cursorBefore = $this->deliveryCursor($this->bob);
        $drawn = $this->mutate('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $bobDeckId,
            'handZoneId' => $bobSquadId,
        ], $this->version);
        $this->version = $drawn['table']['version'];
        $zonesDrawn = $this->zonesByKey($drawn);
        self::assertSame(3, $zonesDrawn[$seatB . '|deck']['count']);
        self::assertSame([0, 1, 2], array_column($zonesDrawn[$seatB . '|deck']['cards'], 'position'));
        self::assertSame($squadBefore['count'] + 1, $zonesDrawn[$seatB . '|squad']['count']);
        $drawnCard = $this->cardById($drawn, $drawnCardId);
        self::assertFalse($drawnCard['faceUp']);
        self::assertFalse($drawnCard['hidden']);
        self::assertSame($seatB, $drawnCard['controllerSeatId']);
        self::assertSame($seatB, $drawnCard['ownerSeatId']);
        self::assertNotNull($drawnCard['definitionId']);
        self::assertSame($squadBefore['count'], $drawnCard['position']);
        $this->assertLastMessage($this->bob, 'Берёт карту из колоды в руку');
        $aliceFrame = $this->tailFrame($this->alice, $cursorBefore);
        $bobFrame = $this->tailFrame($this->bob, $cursorBefore);
        $this->assertFrameLacksCard($aliceFrame, $drawnCardId);
        $this->assertFrameHasKey($aliceFrame, 'seat:' . $seatB);
        $this->assertFrameHasKey($aliceFrame, 'zone:' . $bobDeckId);
        $this->assertFrameHasKey($aliceFrame, 'zone:' . $bobSquadId);
        $this->assertFrameHasCard($bobFrame, $drawnCardId);
        $this->assertFrameKeysOnlyTypeId($aliceFrame);
        $this->assertFrameKeysOnlyTypeId($bobFrame);
        $replayChunks = '';
        $this->asAlice();
        $replayQuery = [
            'tableId' => (string) $tableId,
            'lastCursor' => (string) $cursorBefore,
        ];
        $this->runSync($replayQuery, $replayChunks, 1);
        self::assertStringContainsString(
            'id: ' . $tableId . '.' . $aliceFrame['cursor'] . "\nevent: sync\ndata: ",
            $replayChunks,
        );
        self::assertMatchesRegularExpression(
            '/"cursor":' . $aliceFrame['cursor'] . ',"version":' . $this->version . ',/',
            $replayChunks,
        );
        $repeatedChunks = '';
        $this->runSync($replayQuery, $repeatedChunks, 1);
        self::assertSame($replayChunks, $repeatedChunks);
        $this->asBob();

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $aliceZones = $this->zonesByKey($aliceView);
        self::assertTrue($aliceZones[$seatB . '|squad']['hidden']);
        self::assertSame([], $aliceZones[$seatB . '|squad']['cards']);
        self::assertSame(3, $aliceZones[$seatB . '|squad']['count']);
        self::assertSame(3, $aliceView['seats'][1]['handCount']);
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        self::assertSame(3, $bobView['seats'][1]['handCount']);
        $bobOwnView = $this->zonesByKey($bobView);
        self::assertFalse($bobOwnView[$seatB . '|squad']['hidden']);
        self::assertCount(3, $bobOwnView[$seatB . '|squad']['cards']);
        self::assertNotNull($this->cardById($bobView, $drawnCardId)['definition']);
        $aliceSquadId = $this->zonesByKey($aliceView)[$seatA . '|squad']['id'];
        $aliceDeckId = $this->zonesByKey($aliceView)[$seatA . '|deck']['id'];
        $this->failAction('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $bobDeckId,
            'handZoneId' => $aliceSquadId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $aliceDeckId,
            'handZoneId' => $bobSquadId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        // Поворот/переворот публичного резерва, рубашка, счётчик скрытой карты.
        $this->asBob();
        $rotated = $this->mutate('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'rotated' => true,
        ], $this->version);
        $this->version = $rotated['table']['version'];
        self::assertTrue($this->cardById($rotated, $reserveCardId)['rotated']);
        $this->assertLastMessage($this->bob, 'Поворачивает карту «Знамя»', $reserveCardId);
        $closed = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'faceUp' => false,
        ], $this->version);
        $this->version = $closed['table']['version'];
        $closedCard = $this->cardById($closed, $reserveCardId);
        self::assertFalse($closedCard['faceUp']);
        self::assertFalse($closedCard['hidden']);
        self::assertSame($seatB, $closedCard['controllerSeatId']);
        $this->assertLastMessage($this->bob, 'Переворачивает карту');
        $hiddenCounter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $reserveCardId,
            'type' => 'mark',
            'count' => 5,
        ], $this->version);
        $this->version = $hiddenCounter['table']['version'];
        self::assertContains(
            ['type' => 'mark', 'count' => 5],
            $this->cardById($hiddenCounter, $reserveCardId)['counters'],
        );
        $this->assertLastMessage($this->bob, 'Меняет счётчик на скрытой карте');
        $this->asAlice();
        $aliceReserve = $this->cardById($this->getCurrentDetail(), $reserveCardId);
        self::assertTrue($aliceReserve['hidden']);
        self::assertNull($aliceReserve['definitionId']);
        self::assertNull($aliceReserve['definition']);
        self::assertSame([], $aliceReserve['counters']);
        self::assertSame([], $aliceReserve['overrides']);
        $this->failAction('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'rotated' => false,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'faceUp' => true,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->asBob();
        $opened = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'faceUp' => true,
        ], $this->version);
        $this->version = $opened['table']['version'];
        $openedCard = $this->cardById($opened, $reserveCardId);
        self::assertTrue($openedCard['faceUp']);
        self::assertFalse($openedCard['hidden']);
        self::assertNotNull($openedCard['definitionId']);
        self::assertContains(['type' => 'mark', 'count' => 5], $openedCard['counters']);
        $this->assertLastMessage($this->bob, 'Переворачивает карту «Знамя» лицом вверх', $reserveCardId);
        $this->asAlice();
        $aliceOpened = $this->cardById($this->getCurrentDetail(), $reserveCardId);
        self::assertFalse($aliceOpened['hidden']);
        self::assertTrue($aliceOpened['faceUp']);
        self::assertContains(['type' => 'mark', 'count' => 5], $aliceOpened['counters']);

        $this->asBob();
        $sharedCardId = $this->zonesByKey($this->getCurrentDetail())['|shared_deck']['cards'][0]['id'];
        $this->failAction('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $sharedCardId,
            'faceUp' => true,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->asAlice();
        $sharedTopAlice = $this->cardById($this->getCurrentDetail(), $sharedCardId);
        self::assertTrue($sharedTopAlice['hidden']);
        self::assertNull($sharedTopAlice['definitionId']);
        self::assertNull($sharedTopAlice['definition']);
        $this->asBob();
        $sharedTopBob = $this->cardById($this->getCurrentDetail(), $sharedCardId);
        self::assertTrue($sharedTopBob['hidden']);
        self::assertNull($sharedTopBob['definitionId']);
        self::assertNull($sharedTopBob['definition']);

        // transferCard из руки в руку другого занятого стула.
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        $bobSquad = $this->zonesByKey($bobView)[$seatB . '|squad'];
        $transferCardId = $bobSquad['cards'][0]['id'];
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $aliceSquadId = $aliceZones[$seatA . '|squad']['id'];
        $aliceDiscardId = $aliceZones[$seatA . '|discard']['id'];
        $this->asBob();
        $cursorBefore = $this->deliveryCursor($this->bob);
        $transferred = $this->mutate('cardTable.transferCard', [
            'id' => $tableId,
            'cardId' => $transferCardId,
            'targetZoneId' => $aliceSquadId,
        ], $this->version);
        $this->version = $transferred['table']['version'];
        $bobZones = $this->zonesByKey($transferred);
        self::assertSame(2, $bobZones[$seatB . '|squad']['count']);
        self::assertSame(2, $transferred['seats'][1]['handCount']);
        self::assertTrue($bobZones[$seatA . '|squad']['hidden']);
        self::assertSame([], $bobZones[$seatA . '|squad']['cards']);
        self::assertSame(3, $bobZones[$seatA . '|squad']['count']);
        self::assertSame(3, $transferred['seats'][0]['handCount']);
        $this->assertLastMessage($this->bob, 'Передаёт карту из руки');
        $aliceFrame = $this->tailFrame($this->alice, $cursorBefore);
        $bobFrame = $this->tailFrame($this->bob, $cursorBefore);
        $this->assertFrameHasCard($aliceFrame, $transferCardId);
        $this->assertFrameLacksCard($bobFrame, $transferCardId);
        $this->assertFrameHasKey($bobFrame, 'seat:' . $seatA);
        self::assertStringNotContainsString('ownerSeatId', json_encode($aliceFrame) ?: '');
        self::assertStringNotContainsString('ownerSeatId', json_encode($bobFrame) ?: '');

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $aTransferred = $this->cardById($aliceView, $transferCardId);
        self::assertFalse($aTransferred['hidden']);
        self::assertSame($seatB, $aTransferred['ownerSeatId']);
        self::assertSame($seatA, $aTransferred['controllerSeatId']);
        self::assertFalse($aTransferred['faceUp']);
        self::assertNotNull($aTransferred['definitionId']);
        $aZones = $this->zonesByKey($aliceView);
        self::assertTrue($aZones[$seatB . '|squad']['hidden']);
        self::assertSame([], $aZones[$seatB . '|squad']['cards']);
        self::assertSame(3, $aliceView['seats'][0]['handCount']);
        self::assertSame(2, $aliceView['seats'][1]['handCount']);
        $transferredName = $aTransferred['definition']['name'];

        $this->asBob();
        $bobAliceSquad = $this->zonesByKey($this->getCurrentDetail())[$seatA . '|squad'];
        self::assertTrue($bobAliceSquad['hidden']);
        self::assertSame([], $bobAliceSquad['cards']);
        self::assertSame(3, $bobAliceSquad['count']);
        $zoneRaw = json_encode($bobAliceSquad, JSON_UNESCAPED_UNICODE) ?: '';
        self::assertStringNotContainsString((string) $transferCardId, $zoneRaw);
        self::assertStringNotContainsString($transferredName, $zoneRaw);

        $bobView = $this->getCurrentDetail();
        $bobZones = $this->zonesByKey($bobView);
        $stagingCardId = $bobZones[$seatB . '|staging']['cards'][0]['id'];
        $handCardId = $bobZones[$seatB . '|squad']['cards'][0]['id'];
        $this->failAction('cardTable.transferCard', [
            'id' => $tableId,
            'cardId' => $stagingCardId,
            'targetZoneId' => $aliceSquadId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED', 'cardId');
        $this->failAction('cardTable.transferCard', [
            'id' => $tableId,
            'cardId' => $handCardId,
            'targetZoneId' => $bobZones[$seatB . '|squad']['id'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'targetZoneId');
        $this->failAction('cardTable.transferCard', [
            'id' => $tableId,
            'cardId' => $handCardId,
            'targetZoneId' => $aliceDiscardId,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'targetZoneId');

        // dealFromSharedDeck в руку другого стула.
        $bobView = $this->getCurrentDetail();
        $bobZones = $this->zonesByKey($bobView);
        $dealtCardId = $bobZones['|shared_deck']['cards'][0]['id'];
        $cursorBefore = $this->deliveryCursor($this->bob);
        $dealt = $this->mutate('cardTable.dealFromSharedDeck', [
            'id' => $tableId,
            'deckZoneId' => $sharedZoneId,
            'targetZoneId' => $aliceSquadId,
        ], $this->version);
        $this->version = $dealt['table']['version'];
        $bobZones = $this->zonesByKey($dealt);
        self::assertSame(1, $bobZones['|shared_deck']['count']);
        self::assertTrue($bobZones[$seatA . '|squad']['hidden']);
        self::assertSame(4, $bobZones[$seatA . '|squad']['count']);
        self::assertSame(4, $dealt['seats'][0]['handCount']);
        $this->assertLastMessage($this->bob, 'Раздаёт карту из общей колоды в руку');
        $aliceFrame = $this->tailFrame($this->alice, $cursorBefore);
        $bobFrame = $this->tailFrame($this->bob, $cursorBefore);
        $this->assertFrameHasCard($aliceFrame, $dealtCardId);
        $this->assertFrameLacksCard($bobFrame, $dealtCardId);
        $this->assertFrameHasKey($bobFrame, 'seat:' . $seatA);
        self::assertStringNotContainsString('ownerSeatId', json_encode($aliceFrame) ?: '');
        self::assertStringNotContainsString('ownerSeatId', json_encode($bobFrame) ?: '');

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $dealtCard = $this->cardById($aliceView, $dealtCardId);
        self::assertFalse($dealtCard['hidden']);
        self::assertNull($dealtCard['ownerSeatId']);
        self::assertSame($seatA, $dealtCard['controllerSeatId']);
        self::assertFalse($dealtCard['faceUp']);
        self::assertNotNull($dealtCard['definitionId']);
        self::assertSame(4, $this->zonesByKey($aliceView)[$seatA . '|squad']['count']);
        $sharedRemainingId = $this->zonesByKey($aliceView)['|shared_deck']['cards'][0]['id'];
        $aliceShared = $this->cardById($aliceView, $sharedRemainingId);
        self::assertTrue($aliceShared['hidden']);
        self::assertNull($aliceShared['definitionId']);
        $this->asBob();
        $bobShared = $this->cardById($this->getCurrentDetail(), $sharedRemainingId);
        self::assertTrue($bobShared['hidden']);
        self::assertNull($bobShared['definitionId']);
        $this->failAction('cardTable.dealFromSharedDeck', [
            'id' => $tableId,
            'deckZoneId' => $sharedZoneId,
            'targetZoneId' => $bobZones[$seatB . '|squad']['id'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'targetZoneId');

        // Публичный Мастер осады из staging на field для инструментов.
        $bobView = $this->getCurrentDetail();
        $bobZones = $this->zonesByKey($bobView);
        $masterStaging = $this->findCardByDefinitionInZone($bobZones[$seatB . '|staging'], $this->ids['master']);
        $masterCardId = $masterStaging['id'];
        $this->ids['masterCard'] = $masterCardId;
        $fieldZoneId = $bobZones['|field']['id'];
        $moved = $this->mutate('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'targetZoneId' => $fieldZoneId,
            'targetPosition' => 0,
        ], $this->version);
        $this->version = $moved['table']['version'];
        $masterOnField = $this->cardById($moved, $masterCardId);
        self::assertTrue($masterOnField['faceUp']);
        self::assertFalse($masterOnField['hidden']);
        self::assertSame($this->ids['master'], $masterOnField['definitionId']);
        $this->assertLastMessage($this->bob, 'Перемещает карту «Мастер осады»', $masterCardId);

        $this->runCampaignCountersAndOverrides($tableId, $seatA, $seatB, $masterCardId, $fieldZoneId);
        $this->runCampaignLinks($tableId, $seatA, $seatB, $masterCardId, $reserveCardId);
    }

    /**
     * Счётчики, оверрайды и приватность скрытых целей.
     *
     * @param int $tableId Стол.
     * @param int $seatA Стул alice.
     * @param int $seatB Стул bob.
     * @param int $masterCardId Мастер осады на field.
     * @param int $fieldZoneId Зона field.
     *
     * @return void
     */
    private function runCampaignCountersAndOverrides(
        int $tableId,
        int $seatA,
        int $seatB,
        int $masterCardId,
        int $fieldZoneId,
    ): void {
        unset($fieldZoneId);
        $this->asBob();
        $counter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'charge',
            'count' => 3,
        ], $this->version);
        $this->version = $counter['table']['version'];
        self::assertContains(['type' => 'charge', 'count' => 3], $counter['table']['counters']);
        $this->assertLastMessage($this->bob, 'Устанавливает счётчик «charge» = 3 на столе');

        $counter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seatB,
            'type' => 'life',
            'count' => 20,
        ], $this->version);
        $this->version = $counter['table']['version'];
        self::assertContains(['type' => 'life', 'count' => 20], $counter['seats'][1]['counters']);
        $this->assertLastMessage($this->bob, 'Устанавливает счётчик «life» = 20 на стуле');

        $counter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $masterCardId,
            'type' => '+1/+1',
            'count' => 2,
        ], $this->version);
        $this->version = $counter['table']['version'];
        self::assertContains(
            ['type' => '+1/+1', 'count' => 2],
            $this->cardById($counter, $masterCardId)['counters'],
        );
        $this->assertLastMessage($this->bob, 'Устанавливает счётчик «+1/+1» = 2 на карте «Мастер осады»', $masterCardId);

        $counter = $this->mutate('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seatB,
            'type' => 'life',
            'delta' => -3,
        ], $this->version);
        $this->version = $counter['table']['version'];
        self::assertContains(['type' => 'life', 'count' => 17], $counter['seats'][1]['counters']);
        $counter = $this->mutate('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $masterCardId,
            'type' => '+1/+1',
            'delta' => 1,
        ], $this->version);
        $this->version = $counter['table']['version'];
        self::assertContains(
            ['type' => '+1/+1', 'count' => 3],
            $this->cardById($counter, $masterCardId)['counters'],
        );
        $removed = $this->mutate('cardTable.removeCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'charge',
        ], $this->version);
        $this->version = $removed['table']['version'];
        self::assertNotContains('charge', array_column($removed['table']['counters'], 'type'));
        $this->failAction('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'type');
        $this->failAction('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'reaction',
            'count' => 1,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'type');

        $bobZones = $this->zonesByKey($this->getCurrentDetail());
        $hiddenHandCardId = $bobZones[$seatB . '|squad']['cards'][0]['id'];
        $this->ids['hiddenHand'] = $hiddenHandCardId;
        $hiddenCounter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $hiddenHandCardId,
            'type' => 'mark',
            'count' => 4,
        ], $this->version);
        $this->version = $hiddenCounter['table']['version'];
        self::assertContains(
            ['type' => 'mark', 'count' => 4],
            $this->cardById($hiddenCounter, $hiddenHandCardId)['counters'],
        );
        $this->assertLastMessage($this->bob, 'Меняет счётчик на скрытой карте');
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $hiddenZone = $aliceZones[$seatB . '|squad'];
        self::assertTrue($hiddenZone['hidden']);
        self::assertSame([], $hiddenZone['cards']);
        self::assertSame([], $hiddenZone['counters']);
        self::assertStringNotContainsString('mark', json_encode($hiddenZone, JSON_UNESCAPED_UNICODE) ?: '');
        $bobDeckId = $aliceZones[$seatB . '|deck']['id'];
        $commonExileId = $aliceZones['|common_exile']['id'];
        $this->failAction('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $hiddenHandCardId,
            'targetZoneId' => $commonExileId,
            'targetPosition' => 0,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $bobDeckId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        $this->asBob();
        $override = $this->mutate('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'field' => 'power',
            'value' => 5,
            'until' => 'до конца хода',
        ], $this->version);
        $this->version = $override['table']['version'];
        self::assertContains(
            ['field' => 'power', 'value' => 5, 'until' => 'до конца хода'],
            $this->cardById($override, $masterCardId)['overrides'],
        );
        $this->assertLastMessage($this->bob, 'Меняет поле «power» карты «Мастер осады»', $masterCardId);
        $override = $this->mutate('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'field' => 'motto',
            'value' => 'В атаку',
            'until' => 'раунд',
        ], $this->version);
        $this->version = $override['table']['version'];
        $overrides = $this->cardById($override, $masterCardId)['overrides'];
        self::assertContains(['field' => 'motto', 'value' => 'В атаку', 'until' => 'раунд'], $overrides);
        self::assertContains(['field' => 'power', 'value' => 5, 'until' => 'до конца хода'], $overrides);
        self::assertCount(2, $overrides);
        $this->assertLastMessage($this->bob, 'Меняет поле «motto» карты «Мастер осады»', $masterCardId);
        foreach (['hp', 'mana_cost', 'description'] as $invalidField) {
            $this->failAction('cardTable.setOverride', [
                'id' => $tableId,
                'cardId' => $masterCardId,
                'field' => $invalidField,
                'value' => 'x',
                'until' => 'turn',
                'expectedVersion' => $this->version,
            ], 'CARD_INVALID', 'field');
        }
        $this->failAction('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'field' => 'destroy_at_turn_end',
            'value' => true,
            'until' => 'конец хода',
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'field');

        $this->asAlice();
        $aliceMaster = $this->cardById($this->getCurrentDetail(), $masterCardId);
        self::assertContains(['field' => 'power', 'value' => 5, 'until' => 'до конца хода'], $aliceMaster['overrides']);
        self::assertContains(['field' => 'motto', 'value' => 'В атаку', 'until' => 'раунд'], $aliceMaster['overrides']);
        $this->asBob();
        $flippedDown = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'faceUp' => false,
        ], $this->version);
        $this->version = $flippedDown['table']['version'];
        $this->asAlice();
        $hiddenMaster = $this->cardById($this->getCurrentDetail(), $masterCardId);
        self::assertTrue($hiddenMaster['hidden']);
        self::assertNull($hiddenMaster['definitionId']);
        self::assertNull($hiddenMaster['definition']);
        self::assertSame([], $hiddenMaster['counters']);
        self::assertSame([], $hiddenMaster['overrides']);
        $this->asBob();
        $visibleMaster = $this->cardById($this->getCurrentDetail(), $masterCardId);
        self::assertFalse($visibleMaster['hidden']);
        self::assertContains(['type' => '+1/+1', 'count' => 3], $visibleMaster['counters']);
        self::assertContains(['field' => 'power', 'value' => 5, 'until' => 'до конца хода'], $visibleMaster['overrides']);
        $restored = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'faceUp' => true,
        ], $this->version);
        $this->version = $restored['table']['version'];
        $removed = $this->mutate('cardTable.removeOverride', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'field' => 'power',
        ], $this->version);
        $this->version = $removed['table']['version'];
        $remainingFields = array_column($this->cardById($removed, $masterCardId)['overrides'], 'field');
        self::assertNotContains('power', $remainingFields);
        self::assertContains('motto', $remainingFields);
        $this->assertLastMessage($this->bob, 'Убирает изменение поля «power» у карты «Мастер осады»', $masterCardId);
        unset($seatA);
    }

    /**
     * Связи attach/embed между публичными табличными картами.
     *
     * @param int $tableId Стол.
     * @param int $seatA Стул alice.
     * @param int $seatB Стул bob.
     * @param int $masterCardId Мастер осады на field.
     * @param int $reserveCardId Знамя в reserve.
     *
     * @return void
     */
    private function runCampaignLinks(
        int $tableId,
        int $seatA,
        int $seatB,
        int $masterCardId,
        int $reserveCardId,
    ): void {
        $this->asBob();
        $linkAttach = $this->mutate('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $reserveCardId,
            'childInstanceId' => $masterCardId,
            'kind' => 'attach',
        ], $this->version);
        $this->version = $linkAttach['table']['version'];
        $attachLink = $this->findLink($linkAttach, $reserveCardId, $masterCardId, 'attach');
        self::assertSame(['id', 'parentInstanceId', 'childInstanceId', 'kind', 'position'], array_keys($attachLink));
        self::assertSame(0, $attachLink['position']);
        $attachLinkId = $attachLink['id'];
        $this->assertLastMessage(
            $this->bob,
            'Прикрепляет карту «Мастер осады» к карте «Знамя»',
            $reserveCardId,
        );
        $linkEmbed = $this->mutate('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $reserveCardId,
            'childInstanceId' => $masterCardId,
            'kind' => 'embed',
            'position' => 1,
        ], $this->version);
        $this->version = $linkEmbed['table']['version'];
        $embedLink = $this->findLink($linkEmbed, $reserveCardId, $masterCardId, 'embed');
        self::assertSame(1, $embedLink['position']);
        $embedLinkId = $embedLink['id'];
        $linkIds = array_column($linkEmbed['links'], 'id');
        self::assertLessThan(array_search($embedLinkId, $linkIds, true), array_search($attachLinkId, $linkIds, true));

        $this->failAction('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $reserveCardId,
            'childInstanceId' => $reserveCardId,
            'kind' => 'attach',
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'childInstanceId');
        $this->failAction('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $reserveCardId,
            'childInstanceId' => $masterCardId,
            'kind' => 'attach',
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'childInstanceId');
        $this->failAction('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $masterCardId,
            'childInstanceId' => $reserveCardId,
            'kind' => 'attach',
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'childInstanceId');

        $this->asAlice();
        $aliceLinks = $this->getCurrentDetail()['links'];
        self::assertContains($attachLinkId, array_column($aliceLinks, 'id'));
        self::assertContains($embedLinkId, array_column($aliceLinks, 'id'));
        $this->asBob();
        $linkHidden = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'faceUp' => false,
        ], $this->version);
        $this->version = $linkHidden['table']['version'];
        $this->asAlice();
        $hiddenLinks = $this->getCurrentDetail()['links'];
        self::assertNotContains($attachLinkId, array_column($hiddenLinks, 'id'));
        self::assertNotContains($embedLinkId, array_column($hiddenLinks, 'id'));
        $this->asBob();
        $bobHiddenLinks = $this->getCurrentDetail()['links'];
        self::assertContains($attachLinkId, array_column($bobHiddenLinks, 'id'));
        self::assertContains($embedLinkId, array_column($bobHiddenLinks, 'id'));
        $unlinked = $this->mutate('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'faceUp' => true,
        ], $this->version);
        $this->version = $unlinked['table']['version'];
        $unlinked = $this->mutate('cardTable.unlinkCard', [
            'id' => $tableId,
            'linkId' => $attachLinkId,
        ], $this->version);
        $this->version = $unlinked['table']['version'];
        self::assertNotContains($attachLinkId, array_column($unlinked['links'], 'id'));
        self::assertContains($embedLinkId, array_column($unlinked['links'], 'id'));
        $unlinked = $this->mutate('cardTable.unlinkCard', [
            'id' => $tableId,
            'linkId' => $embedLinkId,
        ], $this->version);
        $this->version = $unlinked['table']['version'];
        self::assertSame([], $unlinked['links']);
        unset($seatA, $seatB);
    }

    /**
     * Фишки/копии, стек, ход/раунд/фаза, поворот/разворот, resetHand, доуборка и удаление фишки.
     *
     * @return void
     */
    private function runCampaignRoundTokensStack(): void
    {
        $tableId = $this->tableId;
        $seatA = $this->ids['seatAlice'];
        $seatB = $this->ids['seatBob'];
        $this->asBob();
        $bobZones = $this->zonesByKey($this->getCurrentDetail());
        $masterCardId = $this->ids['masterCard'];
        $fieldZoneId = $this->ids['fieldZone'];
        $reserveCardId = $this->ids['reserveCard'];
        $stagingZoneId = $bobZones[$seatB . '|staging']['id'];

        // Фишка из определения и копия из исходного экземпляра.
        $tokenCreated = $this->mutate('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $this->ids['master'],
            'targetZoneId' => $fieldZoneId,
            'overrides' => [
                ['field' => 'power', 'value' => 9, 'until' => 'до конца хода'],
                ['field' => 'destroy_at_turn_end', 'value' => true, 'until' => 'конец хода'],
            ],
        ], $this->version);
        $this->version = $tokenCreated['table']['version'];
        $fieldCards = $this->zonesByKey($tokenCreated)['|field']['cards'];
        $tokenA = $fieldCards[count($fieldCards) - 1];
        self::assertTrue($tokenA['isToken']);
        self::assertTrue($tokenA['faceUp']);
        self::assertSame($seatB, $tokenA['ownerSeatId']);
        self::assertSame($seatB, $tokenA['controllerSeatId']);
        self::assertSame($this->ids['master'], $tokenA['definitionId']);
        self::assertNull($tokenA['sourceInstanceId']);
        self::assertSame(['destroy_at_turn_end', 'power'], array_column($tokenA['overrides'], 'field'));
        $tokenAId = $tokenA['id'];
        $this->ids['tokenA'] = $tokenAId;
        $this->assertLastMessage($this->bob, 'Создаёт фишку «Мастер осады»', $tokenAId);

        $copyCreated = $this->mutate('cardTable.createToken', [
            'id' => $tableId,
            'sourceInstanceId' => $masterCardId,
            'targetZoneId' => $stagingZoneId,
        ], $this->version);
        $this->version = $copyCreated['table']['version'];
        $stagingCards = $this->zonesByKey($copyCreated)[$seatB . '|staging']['cards'];
        $tokenB = $stagingCards[count($stagingCards) - 1];
        self::assertTrue($tokenB['isToken']);
        self::assertSame($this->ids['master'], $tokenB['definitionId']);
        self::assertSame($masterCardId, $tokenB['sourceInstanceId']);
        self::assertSame($seatB, $tokenB['ownerSeatId']);
        self::assertSame($seatB, $tokenB['controllerSeatId']);
        self::assertSame([], $tokenB['overrides']);
        $tokenBId = $tokenB['id'];
        $this->ids['tokenB'] = $tokenBId;
        $this->assertLastMessage($this->bob, 'Создаёт копию карты «Мастер осады»', $tokenBId);
        self::assertSame(7, array_sum(array_column(
            $this->ok('cardDeck.get', ['id' => $this->ids['deckCampaign']])['entries'],
            'count',
        )));

        $marked = $this->mutate('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $tokenBId,
            'field' => 'destroy_at_turn_end',
            'value' => true,
            'until' => 'конец хода',
        ], $this->version);
        $this->version = $marked['table']['version'];
        $charged = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $tokenBId,
            'type' => 'charge',
            'count' => 1,
        ], $this->version);
        $this->version = $charged['table']['version'];
        $converted = $this->mutate('cardTable.convertToken', [
            'id' => $tableId,
            'cardId' => $tokenBId,
        ], $this->version);
        $this->version = $converted['table']['version'];
        $convertedCard = $this->cardById($converted, $tokenBId);
        self::assertFalse($convertedCard['isToken']);
        self::assertNull($convertedCard['sourceInstanceId']);
        self::assertNotContains('destroy_at_turn_end', array_column($convertedCard['overrides'], 'field'));
        self::assertContains(['type' => 'charge', 'count' => 1], $convertedCard['counters']);
        self::assertSame($this->ids['master'], $convertedCard['definitionId']);
        $this->assertLastMessage($this->bob, 'Превращает фишку «Мастер осады» в карту', $tokenBId);
        $this->failAction('cardTable.convertToken', [
            'id' => $tableId,
            'cardId' => $tokenBId,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'cardId');
        $this->failAction('cardTable.deleteToken', [
            'id' => $tableId,
            'cardId' => $tokenBId,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'cardId');

        // Стек LIFO: push, pop, запрет не-верхней, mass stackToGraveyard.
        $zones = $this->zonesByKey($this->getCurrentDetail());
        $stackZoneId = $zones['|stack']['id'];
        $commonGraveId = $zones['|common_grave']['id'];
        $pushed = $this->mutate('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'stackZoneId' => $stackZoneId,
        ], $this->version);
        $this->version = $pushed['table']['version'];
        self::assertSame([$masterCardId], array_column($this->zonesByKey($pushed)['|stack']['cards'], 'id'));
        $this->assertLastMessage($this->bob, 'Кладёт карту «Мастер осады» в стек', $masterCardId);
        $pushed = $this->mutate('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'stackZoneId' => $stackZoneId,
        ], $this->version);
        $this->version = $pushed['table']['version'];
        $stackCards = $this->zonesByKey($pushed)['|stack']['cards'];
        self::assertSame([$masterCardId, $reserveCardId], array_column($stackCards, 'id'));
        self::assertSame([0, 1], array_column($stackCards, 'position'));
        $this->assertLastMessage($this->bob, 'Кладёт карту «Знамя» в стек', $reserveCardId);
        $this->failAction('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $masterCardId,
            'targetZoneId' => $commonGraveId,
            'targetPosition' => 0,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'cardId');
        $popped = $this->mutate('cardTable.popFromStack', [
            'id' => $tableId,
            'stackZoneId' => $stackZoneId,
            'targetZoneId' => $fieldZoneId,
        ], $this->version);
        $this->version = $popped['table']['version'];
        self::assertSame([$masterCardId], array_column($this->zonesByKey($popped)['|stack']['cards'], 'id'));
        $poppedBanner = $this->cardById($popped, $reserveCardId);
        self::assertTrue($poppedBanner['faceUp']);
        self::assertSame($fieldZoneId, $poppedBanner['zoneId']);
        $this->assertLastMessage($this->bob, 'Снимает карту «Знамя» со стека', $reserveCardId);
        $refilled = $this->mutate('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $reserveCardId,
            'stackZoneId' => $stackZoneId,
        ], $this->version);
        $this->version = $refilled['table']['version'];
        $this->asAlice();
        $cleared = $this->mutate('cardTable.stackToGraveyard', [
            'id' => $tableId,
            'stackZoneId' => $stackZoneId,
            'graveyardZoneId' => $commonGraveId,
        ], $this->version);
        $this->version = $cleared['table']['version'];
        $zonesCleared = $this->zonesByKey($cleared);
        self::assertSame(0, $zonesCleared['|stack']['count']);
        self::assertSame(
            [$masterCardId, $reserveCardId],
            array_column($zonesCleared['|common_grave']['cards'], 'id'),
        );
        self::assertSame([0, 1], array_column($zonesCleared['|common_grave']['cards'], 'position'));
        $this->assertLastMessage($this->alice, 'Переносит 2 карт из стека в кладбище');
        $emptyClear = $this->mutate('cardTable.stackToGraveyard', [
            'id' => $tableId,
            'stackZoneId' => $stackZoneId,
            'graveyardZoneId' => $commonGraveId,
        ], $this->version);
        $this->version = $emptyClear['table']['version'];
        self::assertSame(0, $this->zonesByKey($emptyClear)['|stack']['count']);
        $this->assertLastMessage($this->alice, 'Переносит стек в кладбище');

        // Ход/раунд/фаза и порядок проверок.
        $this->asBob();
        $this->failAction('cardTable.setRound', [
            'id' => $tableId,
            'round' => 2,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.setPhase', [
            'id' => $tableId,
            'phase' => 'Антэп',
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->asAlice();
        $turned = $this->mutate('cardTable.setTurn', [
            'id' => $tableId,
            'targetSeatId' => $seatB,
        ], $this->version);
        $this->version = $turned['table']['version'];
        self::assertSame($seatB, $turned['table']['turnSeatId']);
        $this->assertLastMessage($this->alice, 'Передаёт ход на стул 2');
        $this->asBob();
        $rounded = $this->mutate('cardTable.setRound', [
            'id' => $tableId,
            'round' => 2,
        ], $this->version);
        $this->version = $rounded['table']['version'];
        self::assertSame(2, $rounded['table']['round']);
        self::assertSame($seatB, $rounded['table']['turnSeatId']);
        self::assertSame('', $rounded['table']['phase']);
        $this->assertLastMessage($this->bob, 'Устанавливает раунд 2');
        $phased = $this->mutate('cardTable.setPhase', [
            'id' => $tableId,
            'phase' => '  Бой  ',
        ], $this->version);
        $this->version = $phased['table']['version'];
        self::assertSame('Бой', $phased['table']['phase']);
        $this->assertLastMessage($this->bob, 'Устанавливает фазу «Бой»');
        $this->failAction('cardTable.setRound', [
            'id' => $tableId,
            'round' => -1,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'round');
        $this->failAction('cardTable.setPhase', [
            'id' => $tableId,
            'phase' => str_repeat('a', 65),
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'phase');
        $this->asAlice();
        $rounded = $this->mutate('cardTable.setRound', [
            'id' => $tableId,
            'round' => 3,
        ], $this->version);
        $this->version = $rounded['table']['version'];
        self::assertSame(3, $rounded['table']['round']);
        $phased = $this->mutate('cardTable.setPhase', [
            'id' => $tableId,
            'phase' => 'Антэп',
        ], $this->version);
        $this->version = $phased['table']['version'];
        self::assertSame('Антэп', $phased['table']['phase']);
        $this->failAction('cardTable.setTurn', [
            'id' => $tableId,
            'targetSeatId' => $seatA,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');

        // Маркер destroy_at_turn_end не снимается сам.
        $this->asBob();
        $tokenAfterProgress = $this->cardById($this->getCurrentDetail(), $tokenAId);
        self::assertContains(
            ['field' => 'destroy_at_turn_end', 'value' => true, 'until' => 'конец хода'],
            $tokenAfterProgress['overrides'],
        );
        self::assertContains(['field' => 'power', 'value' => 9, 'until' => 'до конца хода'], $tokenAfterProgress['overrides']);

        // Поворот и untapMine: чужие карты не трогаются.
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $aliceStagingCardId = $aliceZones[$seatA . '|staging']['cards'][0]['id'];
        $rotated = $this->mutate('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $aliceStagingCardId,
            'rotated' => true,
        ], $this->version);
        $this->version = $rotated['table']['version'];
        $this->asBob();
        $bobZones = $this->zonesByKey($this->getCurrentDetail());
        $bobStagingCardId = $bobZones[$seatB . '|staging']['cards'][0]['id'];
        $bobRotated = $this->mutate('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $bobStagingCardId,
            'rotated' => true,
        ], $this->version);
        $this->version = $bobRotated['table']['version'];
        $untapped = $this->mutate('cardTable.untapMine', ['id' => $tableId], $this->version);
        $this->version = $untapped['table']['version'];
        self::assertFalse($this->cardById($untapped, $bobStagingCardId)['rotated']);
        $this->asAlice();
        $afterUntap = $this->getCurrentDetail();
        self::assertTrue($this->cardById($afterUntap, $aliceStagingCardId)['rotated']);
        self::assertFalse($this->cardById($afterUntap, $bobStagingCardId)['rotated']);

        // resetHand: своя рука в своё кладбище.
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        $bobZones = $this->zonesByKey($bobView);
        $bobSquadZone = $bobZones[$seatB . '|squad'];
        $bobDiscardZone = $bobZones[$seatB . '|discard'];
        $movedHandIds = array_column($bobSquadZone['cards'], 'id');
        self::assertCount(2, $movedHandIds);
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $aliceSquadId = $aliceZones[$seatA . '|squad']['id'];
        $aliceDiscardId = $aliceZones[$seatA . '|discard']['id'];
        $this->asBob();
        $this->failAction('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $aliceSquadId,
            'graveyardZoneId' => $bobDiscardZone['id'],
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $bobSquadZone['id'],
            'graveyardZoneId' => $aliceDiscardId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->failAction('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $bobDiscardZone['id'],
            'graveyardZoneId' => $bobSquadZone['id'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID');
        $cursorBefore = $this->deliveryCursor($this->bob);
        $reset = $this->mutate('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $bobSquadZone['id'],
            'graveyardZoneId' => $bobDiscardZone['id'],
        ], $this->version);
        $this->version = $reset['table']['version'];
        $zonesReset = $this->zonesByKey($reset);
        self::assertSame(0, $zonesReset[$seatB . '|squad']['count']);
        self::assertSame(0, $reset['seats'][1]['handCount']);
        $discardAfter = $zonesReset[$seatB . '|discard'];
        self::assertSame(2, $discardAfter['count']);
        self::assertSame($movedHandIds, array_column($discardAfter['cards'], 'id'));
        self::assertSame([0, 1], array_column($discardAfter['cards'], 'position'));
        foreach ($discardAfter['cards'] as $card) {
            self::assertFalse($card['faceUp']);
            self::assertSame($seatB, $card['controllerSeatId']);
            self::assertSame($seatB, $card['ownerSeatId']);
        }
        self::assertSame(4, $reset['seats'][0]['handCount']);
        self::assertSame(4, $zonesReset[$seatA . '|squad']['count']);
        $this->assertLastMessage($this->bob, 'Сбрасывает руку в кладбище (2 карт)');
        $aliceFrame = $this->tailFrame($this->alice, $cursorBefore);
        $bobFrame = $this->tailFrame($this->bob, $cursorBefore);
        foreach ($movedHandIds as $movedHandId) {
            $this->assertFrameHasCard($aliceFrame, $movedHandId);
            $this->assertFrameHasCard($bobFrame, $movedHandId);
        }
        $this->assertFrameKeysOnlyTypeId($aliceFrame);
        $this->assertFrameKeysOnlyTypeId($bobFrame);
        self::assertStringNotContainsString('definitionId', json_encode($aliceFrame) ?: '');
        self::assertStringNotContainsString('definitionId', json_encode($bobFrame) ?: '');

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $aliceZones = $this->zonesByKey($aliceView);
        $aliceDiscard = $aliceZones[$seatB . '|discard'];
        self::assertFalse($aliceDiscard['hidden']);
        self::assertSame(2, $aliceDiscard['count']);
        foreach ($aliceDiscard['cards'] as $card) {
            self::assertContains($card['id'], $movedHandIds);
            self::assertFalse($card['faceUp']);
            // Сброс раскрывает карты всем по kind.
            self::assertFalse($card['hidden']);
            self::assertNotNull($card['definitionId']);
            self::assertNotNull($card['definition']);
        }
        $this->asBob();
        $bobDiscardView = $this->zonesByKey($this->getCurrentDetail())[$seatB . '|discard'];
        foreach ($bobDiscardView['cards'] as $card) {
            self::assertFalse($card['hidden']);
            self::assertNotNull($card['definition']);
        }
        $hiddenHandInDiscard = $this->cardById($this->getCurrentDetail(), $this->ids['hiddenHand']);
        self::assertContains(['type' => 'mark', 'count' => 4], $hiddenHandInDiscard['counters']);

        // Пустая общая колода отклоняется, затем карта возвращается в общую колоду.
        $this->asAlice();
        $aliceZones = $this->zonesByKey($this->getCurrentDetail());
        $sharedZoneId = $aliceZones['|shared_deck']['id'];
        $bobSquadId = $aliceZones[$seatB . '|squad']['id'];
        $lastSharedDeal = $this->mutate('cardTable.dealFromSharedDeck', [
            'id' => $tableId,
            'deckZoneId' => $sharedZoneId,
            'targetZoneId' => $bobSquadId,
        ], $this->version);
        $this->version = $lastSharedDeal['table']['version'];
        self::assertSame(0, $this->zonesByKey($lastSharedDeal)['|shared_deck']['count']);
        $this->failAction('cardTable.dealFromSharedDeck', [
            'id' => $tableId,
            'deckZoneId' => $sharedZoneId,
            'targetZoneId' => $bobSquadId,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'deckZoneId');
        $aliceSquadCardId = $this->zonesByKey($this->getCurrentDetail())[$seatA . '|squad']['cards'][0]['id'];
        $backToShared = $this->mutate('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $aliceSquadCardId,
            'targetZoneId' => $sharedZoneId,
            'targetPosition' => 0,
        ], $this->version);
        $this->version = $backToShared['table']['version'];
        $sharedBack = $this->zonesByKey($backToShared)['|shared_deck'];
        self::assertSame(1, $sharedBack['count']);
        self::assertFalse($sharedBack['cards'][0]['faceUp']);
        self::assertNull($sharedBack['cards'][0]['controllerSeatId']);
        self::assertTrue($sharedBack['cards'][0]['hidden']);
        self::assertNull($sharedBack['cards'][0]['definitionId']);

        // stackToGraveyard в личное кладбище.
        $this->asBob();
        $bobZones = $this->zonesByKey($this->getCurrentDetail());
        $bannerGraveCard = $this->findCardByDefinitionInZone($bobZones['|common_grave'], $this->ids['banner']);
        $bannerGraveId = $bannerGraveCard['id'];
        $pushedBanner = $this->mutate('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $bannerGraveId,
            'stackZoneId' => $stackZoneId,
        ], $this->version);
        $this->version = $pushedBanner['table']['version'];
        $toDiscard = $this->mutate('cardTable.stackToGraveyard', [
            'id' => $tableId,
            'stackZoneId' => $stackZoneId,
            'graveyardZoneId' => $bobZones[$seatB . '|discard']['id'],
        ], $this->version);
        $this->version = $toDiscard['table']['version'];
        $zonesDiscard = $this->zonesByKey($toDiscard);
        self::assertSame(0, $zonesDiscard['|stack']['count']);
        self::assertSame(3, $zonesDiscard[$seatB . '|discard']['count']);
        $bannerInDiscard = $this->cardById($toDiscard, $bannerGraveId);
        self::assertSame($bobZones[$seatB . '|discard']['id'], $bannerInDiscard['zoneId']);
        self::assertTrue($bannerInDiscard['faceUp']);
        self::assertSame($seatB, $bannerInDiscard['controllerSeatId']);
        self::assertSame(2, $bannerInDiscard['position']);
        $this->assertLastMessage($this->bob, 'Переносит карту «Знамя» из стека в кладбище', $bannerGraveId);

        // Удаление фишки: чистка счётчиков/оверрайдов/связей и переиндексация зоны.
        $moved = $this->mutate('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $this->ids['tokenB'],
            'targetZoneId' => $fieldZoneId,
            'targetPosition' => 1,
        ], $this->version);
        $this->version = $moved['table']['version'];
        $tokenCounter = $this->mutate('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $tokenAId,
            'type' => 'mark',
            'count' => 2,
        ], $this->version);
        $this->version = $tokenCounter['table']['version'];
        $tokenLink = $this->mutate('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $tokenAId,
            'childInstanceId' => $masterCardId,
            'kind' => 'attach',
        ], $this->version);
        $this->version = $tokenLink['table']['version'];
        $tokenLinkId = $this->findLink($tokenLink, $tokenAId, $masterCardId, 'attach')['id'];
        $deleted = $this->mutate('cardTable.deleteToken', [
            'id' => $tableId,
            'cardId' => $tokenAId,
        ], $this->version);
        $this->version = $deleted['table']['version'];
        $fieldAfterDelete = $this->zonesByKey($deleted)['|field'];
        self::assertSame(1, $fieldAfterDelete['count']);
        self::assertSame($this->ids['tokenB'], $fieldAfterDelete['cards'][0]['id']);
        self::assertSame(0, $fieldAfterDelete['cards'][0]['position']);
        self::assertNotContains($tokenLinkId, array_column($deleted['links'], 'id'));
        $this->assertLastMessage($this->bob, 'Удаляет фишку «Мастер осады»', $tokenAId);
        self::assertSame(0, $this->countRows(CardCounterTable::class, ['=target_id' => $tokenAId]));
        self::assertSame(0, $this->countRows(CardOverrideTable::class, ['=instance_id' => $tokenAId]));
        self::assertSame(0, $this->countRows(CardLinkTable::class, ['=parent_instance_id' => $tokenAId]));
        self::assertSame(0, $this->countRows(CardLinkTable::class, ['=child_instance_id' => $tokenAId]));
        unset($seatA);
    }

    /**
     * Завершение, архив, права/гость, read-only SSE и целостность Chat.
     *
     * @return void
     */
    private function finishCampaignAndVerifyArchive(): void
    {
        $tableId = $this->tableId;
        $seatA = $this->ids['seatAlice'];
        $seatB = $this->ids['seatBob'];

        $this->asAlice();
        $aliceView = $this->getCurrentDetail();
        $aliceZones = $this->zonesByKey($aliceView);
        self::assertTrue($aliceZones[$seatB . '|squad']['hidden']);
        self::assertSame([], $aliceZones[$seatB . '|squad']['cards']);
        self::assertSame(1, $aliceZones[$seatB . '|squad']['count']);
        self::assertSame(1, $aliceView['seats'][1]['handCount']);
        self::assertSame(3, $aliceView['seats'][0]['handCount']);
        $aliceShared = $aliceZones['|shared_deck'];
        self::assertSame(1, $aliceShared['count']);
        self::assertTrue($aliceShared['cards'][0]['hidden']);
        self::assertNull($aliceShared['cards'][0]['definitionId']);
        self::assertNull($aliceShared['cards'][0]['definition']);
        $this->asBob();
        $bobView = $this->getCurrentDetail();
        $bobZones = $this->zonesByKey($bobView);
        self::assertTrue($bobZones[$seatA . '|squad']['hidden']);
        self::assertSame([], $bobZones[$seatA . '|squad']['cards']);
        self::assertSame(3, $bobZones[$seatA . '|squad']['count']);
        self::assertSame(3, $bobView['seats'][0]['handCount']);
        self::assertSame(1, $bobView['seats'][1]['handCount']);
        $bobShared = $bobZones['|shared_deck']['cards'][0];
        self::assertTrue($bobShared['hidden']);
        self::assertNull($bobShared['definitionId']);
        self::assertNull($bobShared['definition']);

        $this->failAction('cardTable.finish', [
            'id' => $tableId,
            'expectedVersion' => $this->version,
        ], 'CARD_TABLE_DENIED');
        $this->asCarol();
        $this->failAction('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $this->ids['reserveCard'],
            'rotated' => true,
            'expectedVersion' => $this->version,
        ], 'CARD_NOT_FOUND');
        $this->failAction('cardTable.setRound', [
            'id' => $tableId,
            'round' => 4,
            'expectedVersion' => $this->version,
        ], 'CARD_NOT_FOUND');
        $this->asGuest();
        $this->failAction('cardTable.rotateCard', [
            'id' => $tableId,
            'cardId' => $this->ids['reserveCard'],
            'rotated' => true,
            'expectedVersion' => $this->version,
        ], 'AUTH_REQUIRED');
        $this->failAction('cardTable.setRound', [
            'id' => $tableId,
            'round' => 4,
            'expectedVersion' => $this->version,
        ], 'AUTH_REQUIRED');

        $beforeFinishCursor = $this->deliveryCursor($this->alice);
        $this->asAlice();
        $finished = $this->mutate('cardTable.finish', ['id' => $tableId], $this->version);
        $this->version = $finished['table']['version'];
        self::assertSame('finished', $finished['table']['status']);
        self::assertSame($this->chatId, $finished['table']['chatId']);
        $this->assertLastMessage($this->alice, 'Завершает стол');
        $chats = $this->chats();
        $members = $chats->getMemberIds($this->chatId);
        sort($members);
        $expectedMembers = [$this->alice, $this->bob];
        sort($expectedMembers);
        self::assertSame($expectedMembers, $members);
        self::assertSame('card_table', $chats->getById($this->chatId)->getType());
        self::assertSame('Стол сшибки', $chats->getById($this->chatId)->getName());
        self::assertGreaterThan(0, $chats->findMessagePage($this->chatId, $this->bob, 1, 0)->getTotal());

        $finishFrame = $this->tailFrame($this->alice, $beforeFinishCursor);
        $finishCursor = $finishFrame['cursor'];
        self::assertSame($this->version, $finishFrame['version']);
        $this->assertFrameHasKey($finishFrame, 'table:' . $tableId);
        $finishReplayQuery = [
            'tableId' => (string) $tableId,
            'lastCursor' => (string) $beforeFinishCursor,
        ];
        $finishReplayChunks = '';
        $this->asAlice();
        $this->runSync($finishReplayQuery, $finishReplayChunks, 1);
        self::assertStringContainsString(
            'id: ' . $tableId . '.' . $finishCursor . "\nevent: sync\ndata: ",
            $finishReplayChunks,
        );
        $finishRepeatedChunks = '';
        $this->runSync($finishReplayQuery, $finishRepeatedChunks, 1);
        self::assertSame($finishReplayChunks, $finishRepeatedChunks);

        $this->asAlice();
        $archiveAlice = $this->getCurrentDetail();
        self::assertSame('finished', $archiveAlice['table']['status']);
        self::assertTrue($this->zonesByKey($archiveAlice)[$seatB . '|squad']['hidden']);
        self::assertSame(1, $this->zonesByKey($archiveAlice)[$seatB . '|squad']['count']);
        self::assertTrue($this->zonesByKey($archiveAlice)['|shared_deck']['cards'][0]['hidden']);
        $this->asBob();
        $archiveBob = $this->getCurrentDetail();
        self::assertSame('finished', $archiveBob['table']['status']);
        self::assertTrue($this->zonesByKey($archiveBob)[$seatA . '|squad']['hidden']);
        self::assertSame(3, $this->zonesByKey($archiveBob)[$seatA . '|squad']['count']);
        self::assertTrue($this->zonesByKey($archiveBob)['|shared_deck']['cards'][0]['hidden']);

        $this->asBob();
        $this->failAction('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $this->zonesByKey($archiveBob)[$seatB . '|deck']['id'],
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'status');
        $this->failAction('cardTable.setRound', [
            'id' => $tableId,
            'round' => 1,
            'expectedVersion' => $this->version,
        ], 'CARD_INVALID', 'status');

        $this->asCarol();
        $this->failAction('cardTable.get', ['id' => $tableId], 'CARD_NOT_FOUND');
        $carolHidden = $this->ok('cardTable.findPage', ['includeFinished' => false]);
        self::assertNotContains($tableId, array_column($carolHidden['items'], 'id'));
        $carolFinished = $this->ok('cardTable.findPage', ['includeFinished' => true]);
        self::assertNotContains($tableId, array_column($carolFinished['items'], 'id'));
        $this->asGuest();
        $this->failAction('cardTable.findPage', null, 'AUTH_REQUIRED');
        $this->failAction('cardTable.get', ['id' => $tableId], 'AUTH_REQUIRED');

        $this->asAlice();
        $pageDefault = $this->ok('cardTable.findPage', ['includeFinished' => false]);
        self::assertNotContains($tableId, array_column($pageDefault['items'], 'id'));
        $pageAlice = $this->ok('cardTable.findPage', ['includeFinished' => true]);
        $aliceItem = $this->findPageItem($pageAlice, $tableId);
        self::assertSame('finished', $aliceItem['status']);
        self::assertSame('host', $aliceItem['relation']);
        $this->asBob();
        $pageBob = $this->ok('cardTable.findPage', ['includeFinished' => true]);
        $bobItem = $this->findPageItem($pageBob, $tableId);
        self::assertSame('finished', $bobItem['status']);
        self::assertSame('seat', $bobItem['relation']);

        $this->asAlice();
        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId, 'lastCursor' => (string) $finishCursor], $chunks, 15);
        self::assertStringNotContainsString('event: sync', $chunks);
        self::assertStringContainsString(': ping', $chunks);
        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId], $chunks, 1);
        self::assertStringContainsString(
            'id: ' . $tableId . '.' . $finishCursor . "\nevent: sync\ndata: ",
            $chunks,
        );
        self::assertMatchesRegularExpression(
            '/"cursor":' . $finishCursor . ',"version":' . $this->version . ',"keys":\[\]/',
            $chunks,
        );
        $chunks = '';
        $this->asAlice();
        $this->runSync([
            'tableId' => (string) $tableId,
            'lastCursor' => (string) ($finishCursor + 100),
        ], $chunks, 1);
        self::assertStringContainsString(
            'id: ' . $tableId . '.' . $finishCursor . "\nevent: sync\ndata: ",
            $chunks,
        );
        self::assertMatchesRegularExpression(
            '/"cursor":' . $finishCursor . ',"version":' . $this->version . ',"keys":\[\]/',
            $chunks,
        );
        $this->asCarol();
        $this->runSyncExpectError(['tableId' => (string) $tableId], 'CARD_NOT_FOUND');
        $this->asGuest();
        $this->runSyncExpectError(['tableId' => (string) $tableId], 'AUTH_REQUIRED');

        $this->asAlice();
        self::assertSame($this->deliveryCount(), $this->chatMessageCount());
        self::assertSame(1, $this->countChatsOfType($this->alice));
    }

    /**
     * Проверяет мультимножество определений колоды (2/3/1/1) в squad+deck.
     *
     * @param array<string, mixed> $detail JSON.
     * @param bool $onlyAlice Можно проверять только руку alice.
     *
     * @return void
     */
    private function assertDeckMultiset(array $detail, bool $onlyAlice): void
    {
        $zones = $this->zonesByKey($detail);
        $counts = [];
        foreach ($detail['seats'] as $seat) {
            $seatId = $seat['id'];
            if ($onlyAlice && $seatId !== $this->ids['seatAlice']) {
                continue;
            }

            if ($seat['userId'] === null) {
                continue;
            }

            $cards = array_merge(
                $zones[$seatId . '|squad']['cards'] ?? [],
                $zones[$seatId . '|deck']['cards'] ?? [],
            );
            foreach ($cards as $card) {
                $definitionId = (int) ($card['definitionId'] ?? 0);
                $counts[$definitionId] = ($counts[$definitionId] ?? 0) + 1;
            }
        }

        ksort($counts);
        $expected = [
            $this->ids['master'] => 2,
            $this->ids['infantry'] => 3,
            $this->ids['mechanic'] => 1,
            $this->ids['banner'] => 1,
        ];
        ksort($expected);
        self::assertSame($expected, $counts);
    }

    /**
     * Сигнатура физической схемы тестовой БД.
     *
     * @return array{tables: array<int, array<string, mixed>>, columns: array<int, array<string, mixed>>, statistics: array<int, array<string, mixed>>} Сигнатура.
     */
    private function schemaSignature(): array
    {
        $raw = $this->connection()->illuminateConnection();
        $normalize = static function (array $rows): array {
            return array_map(static fn (object $row): array => (array) $row, $rows);
        };

        return [
            'tables' => $normalize($raw->select(
                'select table_name, engine, table_collation from information_schema.tables'
                . ' where table_schema = database() order by table_name',
            )),
            'columns' => $normalize($raw->select(
                'select table_name, column_name, ordinal_position, column_default, is_nullable,'
                . ' column_type, extra, character_set_name, collation_name'
                . ' from information_schema.columns where table_schema = database()'
                . ' order by table_name, ordinal_position',
            )),
            'statistics' => $normalize($raw->select(
                'select table_name, index_name, seq_in_index, column_name, non_unique, index_type'
                . ' from information_schema.statistics where table_schema = database()'
                . ' order by table_name, index_name, seq_in_index',
            )),
        ];
    }

    /**
     * Создаёт строку файла и кладёт байты в фейковое хранилище.
     *
     * @param int $ownerId Владелец.
     * @param FakeFileStorage $storage Хранилище.
     * @param string $contents Байты.
     *
     * @return int Внутренний id файла.
     */
    private function seedImageFile(int $ownerId, FakeFileStorage $storage, string $contents): int
    {
        $storagePath = 'aa/bb/' . bin2hex(random_bytes(16));
        $sourcePath = '/tmp/opencode/card-image-' . bin2hex(random_bytes(8)) . '.png';
        $storage->addSource($sourcePath, $contents, 'image/png');
        $storage->store($sourcePath, $storagePath);

        return $this->gateway()->open(FileTable::class)->records()->add([
            'public_id' => bin2hex(random_bytes(16)),
            'owner_id' => $ownerId,
            'original_name' => 'card.png',
            'mime' => 'image/png',
            'size' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'storage_path' => $storagePath,
            'width' => 10,
            'height' => 10,
            'is_archived' => false,
            'is_derived' => false,
            'archived_at' => null,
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
     * Переключает актора alice с пятью ключами Cards.
     *
     * @return void
     */
    private function asAlice(): void
    {
        $this->setActor($this->alice, [
            CardPermissionKeys::RULESET_MANAGE,
            CardPermissionKeys::RULES_MANAGE,
            CardPermissionKeys::SET_CREATE,
            CardPermissionKeys::DECK_CREATE,
            CardPermissionKeys::TABLE_CREATE,
        ]);
    }

    /**
     * Переключает актора bob без глобальных ключей.
     *
     * @return void
     */
    private function asBob(): void
    {
        $this->setActor($this->bob, []);
    }

    /**
     * Переключает актора carol без глобальных ключей.
     *
     * @return void
     */
    private function asCarol(): void
    {
        $this->setActor($this->carol, []);
    }

    /**
     * Переключает гостя без актора.
     *
     * @return void
     */
    private function asGuest(): void
    {
        $this->setActor(0);
    }

    /**
     * Успешное действие с возвратом data.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed>|null Data.
     */
    private function ok(string $action, mixed $payload = null): array|null
    {
        $response = $this->dispatch($action, $payload);
        self::assertTrue($response['success'], $action . ': ' . json_encode($response, JSON_UNESCAPED_UNICODE));

        return is_array($response['data'] ?? null) ? $response['data'] : null;
    }

    /**
     * Проверяет мутацию: +1 версия, ровно одна строка outbox и одно сообщение Chat.
     *
     * @param string $action Код.
     * @param array<string, mixed> $payload Тело.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return array<string, mixed> CardTableView.
     */
    private function mutate(string $action, array $payload, int $expectedVersion): array
    {
        $before = $this->mutationEnvironmentSnapshot();
        self::assertNotNull($before);
        $payload['expectedVersion'] = $expectedVersion;
        $response = $this->dispatch($action, $payload);
        self::assertTrue($response['success'], $action . ': ' . json_encode($response, JSON_UNESCAPED_UNICODE));
        self::assertIsArray($response['data']);
        $data = $response['data'];
        self::assertSame($expectedVersion + 1, $data['table']['version'] ?? null, $action);
        $after = $this->mutationEnvironmentSnapshot();
        self::assertSame($before['version'] + 1, $after['version'], $action);
        self::assertSame($before['delivery'] + 1, $after['delivery'], $action);
        self::assertSame($before['messages'] + 1, $after['messages'], $action);

        return $data;
    }

    /**
     * Проверяет ошибку без изменения версии, outbox и журнала.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     * @param string $code Код ошибки.
     * @param string|null $field Ожидаемое details.field.
     *
     * @return array<string, mixed> Конверт ошибки.
     */
    private function failAction(string $action, mixed $payload, string $code, ?string $field = null): array
    {
        $before = $this->mutationEnvironmentSnapshot();
        $response = $this->dispatch($action, $payload);
        self::assertFalse($response['success'], $action . ': ' . json_encode($response, JSON_UNESCAPED_UNICODE));
        self::assertSame($code, $response['error']['code'] ?? null, $action);
        if ($field !== null) {
            self::assertSame($field, $response['error']['details']['field'] ?? null, $action);
        }

        if ($before !== null) {
            self::assertSame($before, $this->mutationEnvironmentSnapshot(), $action);
        }

        return $response;
    }

    /**
     * Текущий снимок стола под текущего актора без изменения состояния.
     *
     * @return array<string, mixed> CardTableView.
     */
    private function getCurrentDetail(): array
    {
        $detail = $this->ok('cardTable.get', ['id' => $this->tableId]);
        self::assertIsArray($detail);

        return $detail;
    }

    /**
     * Версия, число строк outbox и сообщений Chat активного стола.
     *
     * @return array{version: int, delivery: int, messages: int}|null Снимок.
     */
    private function mutationEnvironmentSnapshot(): ?array
    {
        if ($this->activeTableId <= 0 || $this->activeChatId <= 0) {
            return null;
        }

        return [
            'version' => $this->tableVersionFromDb(),
            'delivery' => $this->deliveryCount(),
            'messages' => $this->chatMessageCount(),
        ];
    }

    /**
     * Версия строки активного стола из БД.
     *
     * @return int Версия.
     */
    private function tableVersionFromDb(): int
    {
        $row = $this->gateway()->open(CardTableTable::class)->records()->getById($this->activeTableId);
        self::assertIsArray($row);

        return (int) $row['version'];
    }

    /**
     * Число строк outbox активного стола.
     *
     * @return int Число.
     */
    private function deliveryCount(): int
    {
        return count($this->gateway()->open(CardTableDeliveryTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=table_id' => $this->activeTableId],
                'limit' => 1000,
            ]),
        )->rows());
    }

    /**
     * Число сообщений активного чата.
     *
     * @return int Число.
     */
    private function chatMessageCount(): int
    {
        return $this->chats()->findMessagePage($this->activeChatId, $this->alice, 500, 0)->getTotal();
    }

    /**
     * Проверяет, что число сообщений не изменилось после чтения/конфликта.
     *
     * @param int $expected Ожидаемое число.
     *
     * @return void
     */
    private function assertSameMessageCount(int $expected): void
    {
        self::assertSame($expected, $this->chatMessageCount());
    }

    /**
     * Фасад чатов из контейнера Chat.
     *
     * @return IChats Фасад.
     */
    private function chats(): IChats
    {
        $chats = $this->application()->getLocator()->get(IChatContainer::class)->get(IChats::class);
        self::assertInstanceOf(IChats::class, $chats);

        return $chats;
    }

    /**
     * Число chat_table-чатов пользователя.
     *
     * @param int $userId Пользователь.
     *
     * @return int Число.
     */
    private function countChatsOfType(int $userId): int
    {
        $chats = $this->chats();
        $count = 0;
        foreach ($chats->getChatIdsOfUser($userId) as $chatId) {
            if ($chats->getById($chatId)->getType() === 'card_table') {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Последнее сообщение чата с проверкой автора, текста и вложения.
     *
     * @param int $actorId Автор.
     * @param string $expectedContent Текст.
     * @param int|null $expectedCardId Публичная карта в payload.
     *
     * @return void
     */
    private function assertLastMessage(
        int $actorId,
        string $expectedContent,
        ?int $expectedCardId = null,
    ): void {
        $item = $this->chats()->findMessagePage($this->activeChatId, $this->alice, 1, 0)->getItems()[0] ?? null;
        self::assertNotNull($item);
        self::assertSame($actorId, $item->getUserId());
        self::assertSame($expectedContent, $item->getContent());
        $payload = ['tableId' => $this->activeTableId];
        if ($expectedCardId !== null) {
            $payload['cardId'] = $expectedCardId;
        }
        $attachments = $item->getAttachments();
        self::assertCount(1, $attachments);
        self::assertSame('card_table', $attachments[0]['type']);
        self::assertCount(count($payload), $attachments[0]['payload']);
        self::assertEquals($payload, $attachments[0]['payload']);
    }

    /**
     * Строки сервиса доставки от фабрики.
     *
     * @return ICardTableDelivery Доставка.
     */
    private function delivery(): ICardTableDelivery
    {
        return (new CardTableDependencyFactory())->delivery($this->application()->getLocator());
    }

    /**
     * Максимальный курсор outbox для участника.
     *
     * @param int $actorId Учётка.
     *
     * @return int Курсор.
     */
    private function deliveryCursor(int $actorId): int
    {
        return $this->delivery()->open(new RequestActor($actorId, [], false), $this->activeTableId)['cursor'];
    }

    /**
     * Кадр хвоста после курсора.
     *
     * @param int $actorId Учётка.
     * @param int $cursorBefore Курсор.
     *
     * @return array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>} Кадр.
     */
    private function tailFrame(int $actorId, int $cursorBefore): array
    {
        $frame = $this->delivery()->tail(
            new RequestActor($actorId, [], false),
            $this->activeTableId,
            $cursorBefore,
        );
        self::assertNotNull($frame);
        self::assertSame(['cursor', 'version', 'keys'], array_keys($frame));

        return $frame;
    }

    /**
     * Проверяет наличие card-ключа в кадре.
     *
     * @param array<string, mixed> $frame Кадр.
     * @param int $cardId Карта.
     *
     * @return void
     */
    private function assertFrameHasCard(array $frame, int $cardId): void
    {
        $this->assertFrameHasKey($frame, 'card:' . $cardId);
    }

    /**
     * Проверяет отсутствие card-ключа в кадре.
     *
     * @param array<string, mixed> $frame Кадр.
     * @param int $cardId Карта.
     *
     * @return void
     */
    private function assertFrameLacksCard(array $frame, int $cardId): void
    {
        self::assertNotContains('card:' . $cardId, $this->frameKeyNames($frame));
    }

    /**
     * Проверяет наличие ключа type:id в кадре.
     *
     * @param array<string, mixed> $frame Кадр.
     * @param string $key Ключ type:id.
     *
     * @return void
     */
    private function assertFrameHasKey(array $frame, string $key): void
    {
        self::assertContains($key, $this->frameKeyNames($frame));
    }

    /**
     * Имена ключей кадра.
     *
     * @param array<string, mixed> $frame Кадр.
     *
     * @return array<int, string> Ключи.
     */
    private function frameKeyNames(array $frame): array
    {
        $keys = is_array($frame['keys'] ?? null) ? $frame['keys'] : [];

        return array_map(
            static fn (array $key): string => $key['type'] . ':' . $key['id'],
            $keys,
        );
    }

    /**
     * Проверяет, что кадр несёт только cursor/version/keys с type/id.
     *
     * @param array<string, mixed> $frame Кадр.
     *
     * @return void
     */
    private function assertFrameKeysOnlyTypeId(array $frame): void
    {
        self::assertSame(['cursor', 'version', 'keys'], array_keys($frame));
        foreach ($frame['keys'] as $key) {
            self::assertSame(['type', 'id'], array_keys($key));
        }
    }

    /**
     * Запускает sync с fake clock и накапливает байты.
     *
     * @param array<string, mixed> $query Query.
     * @param string $chunks Байты.
     * @param int $ticks Тиков.
     *
     * @return void
     */
    private function runSync(array $query, string &$chunks, int $ticks): void
    {
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $emitter = new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        );
        $clock = new class ($ticks) implements ICardTableSyncClock {
            private int $unix = 1_700_000_000;

            /**
             * @param int $remaining Оставшиеся тики.
             */
            public function __construct(private int $remaining)
            {
            }

            /**
             * @return int Секунды.
             */
            public function now(): int
            {
                return $this->unix;
            }

            /**
             * @param int $seconds Секунды.
             *
             * @return void
             */
            public function sleep(int $seconds): void
            {
                $this->unix += $seconds;
                $this->remaining--;
            }

            /**
             * @return bool Признак.
             */
            public function isAborted(): bool
            {
                return $this->remaining <= 0;
            }
        };
        $sync = new CardTableDeliverySync($deps->userAccess($locator), $this->delivery(), $clock);
        $sync->run($this->request($query), $emitter);
    }

    /**
     * Проверяет ошибку sync до старта потока.
     *
     * @param array<string, mixed> $query Query.
     * @param string $expectedCode Код.
     *
     * @return void
     */
    private function runSyncExpectError(array $query, string $expectedCode): void
    {
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $chunks = '';
        $emitter = new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        );
        $clock = new class () implements ICardTableSyncClock {
            /**
             * @return int Секунды.
             */
            public function now(): int
            {
                return 1;
            }

            /**
             * @param int $seconds Секунды.
             *
             * @return void
             */
            public function sleep(int $seconds): void
            {
                unset($seconds);
            }

            /**
             * @return bool Признак.
             */
            public function isAborted(): bool
            {
                return true;
            }
        };
        $sync = new CardTableDeliverySync($deps->userAccess($locator), $this->delivery(), $clock);
        try {
            $sync->run($this->request($query), $emitter);
            self::fail('ActionException expected: ' . $expectedCode);
        } catch (ActionException $exception) {
            self::assertSame($expectedCode, $exception->getErrorCode());
        }
        self::assertFalse($emitter->hasStarted());
        self::assertSame('', $chunks);
    }

    /**
     * Request-заглушка с строгой картой query.
     *
     * @param array<string, mixed> $query Query.
     *
     * @return IHttpRequest Запрос.
     */
    private function request(array $query): IHttpRequest
    {
        $request = $this->createStub(IHttpRequest::class);
        $request->method('getQueryMap')->willReturn($query);
        $request->method('getQueryValue')->willReturnCallback(
            static fn (string $name): mixed => $query[$name] ?? null,
        );

        return $request;
    }

    /**
     * Зоны JSON по ключу seatId|code.
     *
     * @param array<string, mixed> $detail JSON.
     *
     * @return array<string, array<string, mixed>> Зоны.
     */
    private function zonesByKey(array $detail): array
    {
        $zones = [];
        foreach ($detail['zones'] as $zone) {
            $zones[($zone['seatId'] ?? '') . '|' . $zone['code']] = $zone;
        }

        return $zones;
    }

    /**
     * Карта по id во всех видимых зонах.
     *
     * @param array<string, mixed> $detail JSON.
     * @param int $cardId Id.
     *
     * @return array<string, mixed> Карта.
     */
    private function cardById(array $detail, int $cardId): array
    {
        foreach ($detail['zones'] as $zone) {
            foreach ($zone['cards'] as $card) {
                if ((int) $card['id'] === $cardId) {
                    return $card;
                }
            }
        }

        self::fail('Card not found: ' . $cardId);
    }

    /**
     * Карта определения в зоне.
     *
     * @param array<string, mixed> $zone Зона.
     * @param int $definitionId Определение.
     *
     * @return array<string, mixed> Карта.
     */
    private function findCardByDefinitionInZone(array $zone, int $definitionId): array
    {
        foreach ($zone['cards'] as $card) {
            if (($card['definitionId'] ?? null) === $definitionId) {
                return $card;
            }
        }

        self::fail('Card definition not found in zone: ' . $definitionId);
    }

    /**
     * Связь по паре и виду.
     *
     * @param array<string, mixed> $detail JSON.
     * @param int $parentId Родитель.
     * @param int $childId Потомок.
     * @param string $kind Вид.
     *
     * @return array<string, mixed> Связь.
     */
    private function findLink(array $detail, int $parentId, int $childId, string $kind): array
    {
        foreach ($detail['links'] as $link) {
            if (
                $link['parentInstanceId'] === $parentId
                && $link['childInstanceId'] === $childId
                && $link['kind'] === $kind
            ) {
                return $link;
            }
        }

        self::fail('Link not found: ' . $kind);
    }

    /**
     * Сигнатура карт зоны без позиций для проверки shuffle.
     *
     * @param array<string, mixed> $zone Зона.
     *
     * @return array<int, array<string, mixed>> Сигнатура.
     */
    private function zoneCardSignature(array $zone): array
    {
        $signature = [];
        foreach ($zone['cards'] as $card) {
            $signature[$card['id']] = [
                'zoneId' => $card['zoneId'],
                'faceUp' => $card['faceUp'],
                'rotated' => $card['rotated'],
                'isToken' => $card['isToken'],
                'ownerSeatId' => $card['ownerSeatId'],
                'controllerSeatId' => $card['controllerSeatId'],
                'hidden' => $card['hidden'],
                'definitionId' => $card['definitionId'],
                'sourceInstanceId' => $card['sourceInstanceId'],
            ];
        }
        ksort($signature);

        return $signature;
    }

    /**
     * Число строк таблицы по фильтру.
     *
     * @param class-string<\Mifrial\Core\SmartTable\Table\SmartTableDefinition> $tableClass Таблица.
     * @param array<string, mixed> $filter Фильтр.
     *
     * @return int Число.
     */
    private function countRows(string $tableClass, array $filter): int
    {
        return count($this->gateway()->open($tableClass)->records()->getList(
            ListQuery::fromOptions(['filter' => $filter, 'limit' => 1000]),
        )->rows());
    }

    /**
     * Элемент страницы столов по id.
     *
     * @param array<string, mixed> $page Страница.
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> Элемент.
     */
    private function findPageItem(array $page, int $tableId): array
    {
        foreach ($page['items'] as $item) {
            if ($item['id'] === $tableId) {
                return $item;
            }
        }

        self::fail('Table not found in page: ' . $tableId);
    }
}
