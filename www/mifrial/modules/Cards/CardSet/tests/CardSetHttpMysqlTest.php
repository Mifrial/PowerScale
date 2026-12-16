<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Cards\CardSet\Service\CardPublicImages;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FileByteService;
use Mifrial\Core\File\Service\FilePublicBytes;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\File\Tests\Fixture\ByteCapture;
use Mifrial\Core\File\Tests\Fixture\FakeFileStorage;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;

final class CardSetHttpMysqlTest extends TestCase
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
            'cards_sets',
            $tables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
            },
        );
    }

    /**
     * Сносит таблицы Cards после теста, чтобы не мешать другим группам.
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
     * Гость читает active наборы/карты, манифест по коду (включая inactive).
     *
     * @return void
     */
    public function testPublicReadAndRulesetByCode(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $set = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Набор']);
        self::assertTrue($set['success']);
        $setId = $set['data']['id'];
        self::assertSame(['id', 'ownerId', 'ruleset', 'name', 'active', 'createdAt', 'updatedAt'], array_keys($set['data']));
        $card = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($card['success']);
        self::assertSame(['id', 'setId', 'ruleset', 'form', 'types', 'name', 'fields', 'imageId', 'imageDisplay', 'startingCards', 'startingCounters', 'requiredCards', 'deckable', 'active', 'createdAt', 'updatedAt', 'image', 'files'], array_keys($card['data']));
        self::assertSame('duel', $card['data']['ruleset']);
        self::assertNull($card['data']['image']);
        self::assertSame([], $card['data']['files']);

        $this->setActor(0);
        $page = $this->dispatch('cardSet.findPage', null);
        self::assertTrue($page['success']);
        self::assertSame(1, $page['data']['total']);
        self::assertSame('Набор', $page['data']['items'][0]['name']);
        $got = $this->dispatch('cardSet.get', ['setId' => $setId]);
        self::assertTrue($got['success']);
        $cards = $this->dispatch('card.findPage', ['setId' => $setId, 'form' => 'typed', 'q' => 'Бо', 'ruleset' => 'duel']);
        self::assertTrue($cards['success']);
        self::assertSame(1, $cards['data']['total']);
        $cardGot = $this->dispatch('card.get', ['id' => $card['data']['id']]);
        self::assertTrue($cardGot['success']);
        $typeFilter = $this->dispatch('card.findPage', ['type' => 'fighter']);
        self::assertFalse($typeFilter['success']);
        self::assertSame('INVALID_PARAMS', $typeFilter['error']['code']);

        $rulesets = $this->dispatch('card.getRulesets', null);
        self::assertTrue($rulesets['success']);
        self::assertCount(2, $rulesets['data']);
        $admin = $this->admin();
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $admin->setActive($duelId, false);
        self::assertCount(1, $this->dispatch('card.getRulesets', null)['data']);
        $byCode = $this->dispatch('card.getRulesetByCode', ['code' => 'duel']);
        self::assertTrue($byCode['success']);
        self::assertFalse($byCode['data']['active']);
        self::assertSame('duel', $byCode['data']['manifest']['code']);
        $missing = $this->dispatch('card.getRulesetByCode', ['code' => 'missing']);
        self::assertFalse($missing['success']);
        self::assertSame('CARD_NOT_FOUND', $missing['error']['code']);
        $this->gateway()->open(CardRulesetTable::class)
            ->records()->update($duelId, ['manifest' => ['code' => 'duel']]);
        $broken = $this->dispatch('card.getRulesetByCode', ['code' => 'duel']);
        self::assertFalse($broken['success']);
        self::assertSame('CARD_MANIFEST_INVALID', $broken['error']['code']);
    }

    /**
     * Владение, права и мягкое удаление набора.
     *
     * @return void
     */
    public function testSetOwnershipRightsAndSoftDelete(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'X'])['error']['code']);
        $this->setActor($alice);
        self::assertSame('AUTH_DENIED', $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'X'])['error']['code']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardSet.create', ['ruleset' => 'nope', 'name' => 'X'])['error']['code']);
        $admin = $this->admin();
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $admin->setActive($duelId, false);
        self::assertSame('CARD_INVALID', $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'X'])['error']['code']);
        $created = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => '  Мой набор  ']);
        self::assertTrue($created['success']);
        self::assertSame('Мой набор', $created['data']['name']);
        $setId = $created['data']['id'];

        $this->setActor($bob, [CardPermissionKeys::SET_CREATE]);
        self::assertSame('CARD_SET_DENIED', $this->dispatch('cardSet.update', ['setId' => $setId, 'name' => 'Чужой'])['error']['code']);
        self::assertSame('CARD_SET_DENIED', $this->dispatch('cardSet.deactivate', ['setId' => $setId])['error']['code']);
        $this->setActor($alice);
        $updated = $this->dispatch('cardSet.update', ['setId' => $setId, 'name' => 'Переименован']);
        self::assertTrue($updated['success']);
        self::assertSame('Переименован', $updated['data']['name']);
        $deactivated = $this->dispatch('cardSet.deactivate', ['setId' => $setId]);
        self::assertTrue($deactivated['success']);
        self::assertNull($deactivated['data']);
        self::assertTrue($this->dispatch('cardSet.deactivate', ['setId' => $setId])['success']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardSet.update', ['setId' => $setId, 'name' => 'Нельзя'])['error']['code']);

        $this->setActor(0);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardSet.get', ['setId' => $setId])['error']['code']);
        self::assertSame(0, $this->dispatch('cardSet.findPage', null)['data']['total']);

        $sets = $this->cardSets();
        self::assertFalse($sets->getSet($setId, true)->isActive());
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $second = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'Второй']);
        self::assertGreaterThan($setId, $second['data']['id']);
    }

    /**
     * Создание/правка карт, strict fields, типы полей, фильтры и stale-поля.
     *
     * @return void
     */
    public function testDefinitionValidationFieldsAndStalePreservation(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $fileId = $this->seedFile($alice);

        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'X',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ])['error']['code']);
        $this->setActor($alice);
        self::assertSame('AUTH_DENIED', $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'X',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ])['error']['code']);
        $this->setActor($bob, [CardPermissionKeys::SET_CREATE]);
        self::assertSame('CARD_SET_DENIED', $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'X',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ])['error']['code']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $image = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ]);
        self::assertTrue($image['success']);
        self::assertSame($fileId, $image['data']['imageId']);
        self::assertSame($fileId, $image['data']['image']['id']);
        self::assertArrayNotHasKey('storagePath', $image['data']['image']);

        $listFields = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Список',
            'fields' => [],
            'imageId' => $fileId,
        ]);
        self::assertFalse($listFields['success']);
        self::assertSame('CARD_INVALID', $listFields['error']['code']);
        $noImage = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Без картинки',
            'fields' => new JsonObject([]),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $noImage['error']['code']);
        self::assertSame('imageId', $noImage['error']['details']['field'] ?? null);

        $typed = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject([
                'might' => 3,
                'rules' => '<p>Бой</p>',
                'keywords' => [' человек ', 'человек', 'воин'],
                'stance' => 'Стойка',
                'portrait' => $fileId,
            ]),
            'imageId' => null,
        ]);
        self::assertTrue($typed['success']);
        $typedId = $typed['data']['id'];
        self::assertSame(['человек', 'воин'], $typed['data']['fields']['keywords']);
        self::assertSame($fileId, $typed['data']['files']['portrait']['id']);
        $missingRequired = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Без силы',
            'fields' => new JsonObject(['rules' => '<p>x</p>']),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $missingRequired['error']['code']);
        self::assertSame('fields.might', $missingRequired['error']['details']['field'] ?? null);
        $unknown = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Лишнее',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>x</p>', 'nope' => 1]),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $unknown['error']['code']);

        $admin = $this->admin();
        $duelRecord = $this->cardManifests()->getByCode('duel');
        $manifestData = $duelRecord->getManifest()->toArray();
        $manifestData['types'][0]['fields'][1]['active'] = false;
        $admin->update($duelRecord->getId(), $manifestData);

        $this->setActor($alice);
        $updated = $this->dispatch('card.update', [
            'id' => $typedId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец 2',
            'fields' => new JsonObject(['might' => 4, 'rules' => '<p>Бой</p>', 'portrait' => $fileId]),
            'imageId' => null,
        ]);
        self::assertTrue($updated['success']);
        self::assertSame('Боец 2', $updated['data']['name']);
        self::assertSame(4, $updated['data']['fields']['might']);
        self::assertSame('Стойка', $updated['data']['fields']['stance']);

        $manifestData['types'][0]['fields'][1]['active'] = true;
        $admin->update($duelRecord->getId(), $manifestData);
        $readBack = $this->dispatch('card.get', ['id' => $typedId]);
        self::assertSame('Стойка', $readBack['data']['fields']['stance']);
    }

    /**
     * Выключенная система: только name, при неизменной форме.
     *
     * @return void
     */
    public function testInactiveRulesetUpdateOnlyName(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $fileId = $this->seedFile($alice);
        $secondFileId = $this->seedFile($alice);
        $card = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($card['success']);
        $cardId = $card['data']['id'];
        $imageCard = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Карточка',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ]);
        self::assertTrue($imageCard['success']);
        $imageCardId = $imageCard['data']['id'];
        $admin = $this->admin();
        $admin->setActive($this->cardManifests()->getByCode('duel')->getId(), false);

        self::assertSame('CARD_INVALID', $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Нельзя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ])['error']['code']);
        $renamed = $this->dispatch('card.update', [
            'id' => $cardId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Только имя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($renamed['success']);
        self::assertSame('Только имя', $renamed['data']['name']);
        $renamedImage = $this->dispatch('card.update', [
            'id' => $imageCardId,
            'form' => 'image',
            'types' => [],
            'name' => 'Карточка 2',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ]);
        self::assertTrue($renamedImage['success']);
        self::assertSame('Карточка 2', $renamedImage['data']['name']);

        $invalidPayloads = [
            ['form' => 'typed', 'types' => ['fighter'], 'fields' => new JsonObject(['might' => 4, 'rules' => '<p>Бой</p>']), 'imageId' => null],
            ['form' => 'typed', 'types' => ['fighter'], 'fields' => new JsonObject(['might' => 3]), 'imageId' => null],
            ['form' => 'typed', 'types' => ['fighter', 'scout'], 'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>Бой</p>']), 'imageId' => null],
            ['form' => 'image', 'types' => [], 'fields' => new JsonObject([]), 'imageId' => $fileId],
            ['form' => 'typed', 'types' => ['fighter'], 'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']), 'imageId' => $fileId],
        ];
        foreach ($invalidPayloads as $payload) {
            $update = $this->dispatch('card.update', array_merge(['id' => $cardId, 'name' => 'Имя'], $payload));
            self::assertFalse($update['success']);
            self::assertSame('CARD_INVALID', $update['error']['code']);
        }

        foreach ([$secondFileId, null] as $nextImageId) {
            $update = $this->dispatch('card.update', [
                'id' => $imageCardId,
                'form' => 'image',
                'types' => [],
                'name' => 'Имя',
                'fields' => new JsonObject([]),
                'imageId' => $nextImageId,
            ]);
            self::assertFalse($update['success']);
            self::assertSame('CARD_INVALID', $update['error']['code']);
        }
    }

    /**
     * Неактивные типы: сохранение прежнего разрешено, новый неактивный — нет.
     *
     * @return void
     */
    public function testInactiveTypeAllowedOnlyForSavedTypes(): void
    {
        $manifests = $this->cardManifests();
        $manifests->ensureManifest($manifests->validateManifest(DkiManifest::data()));
        $data = DuelManifest::data();
        $mage = $data['types'][1];
        $mage['code'] = 'mage';
        $mage['title'] = 'Маг';
        $mage['active'] = false;
        $data['types'][] = $mage;
        $admin = $this->admin();
        $duel = $admin->create($data);
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $card = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Разведчик',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($card['success']);
        $cardId = $card['data']['id'];
        $manifestData = $duel->getManifest()->toArray();
        $manifestData['types'][1]['active'] = false;
        $admin->update($duel->getId(), $manifestData);

        $this->setActor($alice);
        $saved = $this->dispatch('card.update', [
            'id' => $cardId,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Разведчик 2',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($saved['success']);
        self::assertSame('Разведчик 2', $saved['data']['name']);
        $this->setActor(0);
        self::assertTrue($this->dispatch('card.get', ['id' => $cardId])['success']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $newInactive = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Нельзя',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>x</p>']),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $newInactive['error']['code']);
        $this->setActor($alice);
        $otherInactive = $this->dispatch('card.update', [
            'id' => $cardId,
            'form' => 'typed',
            'types' => ['fighter', 'mage'],
            'name' => 'Подмена',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $otherInactive['error']['code']);
    }

    /**
     * Мягкое удаление карты и внутренний доступ по id.
     *
     * @return void
     */
    public function testSoftDeleteDefinition(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $cardId = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ])['data']['id'];
        $this->setActor($bob);
        self::assertSame('CARD_SET_DENIED', $this->dispatch('card.deactivate', ['id' => $cardId])['error']['code']);
        $this->setActor($alice);
        $deactivated = $this->dispatch('card.deactivate', ['id' => $cardId]);
        self::assertTrue($deactivated['success']);
        self::assertTrue($this->dispatch('card.deactivate', ['id' => $cardId])['success']);
        $this->setActor(0);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('card.get', ['id' => $cardId])['error']['code']);
        $definitions = $this->definitions();
        self::assertFalse($definitions->getDefinition($cardId, true)->isActive());
        self::setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $newId = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Новая',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ])['data']['id'];
        self::assertGreaterThan($cardId, $newId);
    }

    /**
     * Картинки: владение, архив, очистка и публичный скан.
     *
     * @return void
     */
    public function testImagesArchiveAndPublicAccess(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $storage = new FakeFileStorage();
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $fileId = $this->seedFile($alice, $storage);
        $bobFileId = $this->seedFile($bob, $storage);
        $badImage = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Чужая',
            'fields' => new JsonObject([]),
            'imageId' => $bobFileId,
        ]);
        self::assertSame('CARD_INVALID', $badImage['error']['code']);
        self::assertSame('imageId', $badImage['error']['details']['field'] ?? null);

        $image = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ]);
        self::assertTrue($image['success']);
        $imageId = $image['data']['id'];
        $typed = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Типизированная',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>x</p>', 'portrait' => $fileId]),
            'imageId' => null,
        ]);
        self::assertTrue($typed['success']);

        $this->gateway()->open(FileTable::class)->records()->update($fileId, ['is_archived' => true]);
        $this->setActor(0);
        $read = $this->dispatch('card.get', ['id' => $imageId]);
        self::assertTrue($read['success']);
        self::assertNull($read['data']['image']);
        self::assertSame($fileId, $read['data']['imageId']);
        $typedRead = $this->dispatch('card.get', ['id' => $typed['data']['id']]);
        self::assertSame([], $typedRead['data']['files']);

        $this->setActor($alice);
        $sameImageId = $this->dispatch('card.update', [
            'id' => $imageId,
            'form' => 'image',
            'types' => [],
            'name' => 'Переименована',
            'fields' => new JsonObject([]),
            'imageId' => $fileId,
        ]);
        self::assertTrue($sameImageId['success']);
        $clearImage = $this->dispatch('card.update', [
            'id' => $imageId,
            'form' => 'image',
            'types' => [],
            'name' => 'Без',
            'fields' => new JsonObject([]),
            'imageId' => null,
        ]);
        self::assertSame('CARD_INVALID', $clearImage['error']['code']);
        $clearTyped = $this->dispatch('card.update', [
            'id' => $typed['data']['id'],
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Типизированная 2',
            'fields' => new JsonObject(['might' => 3, 'agility' => 2, 'rules' => '<p>x</p>', 'portrait' => $fileId]),
            'imageId' => null,
        ]);
        self::assertTrue($clearTyped['success']);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $newFileId = $this->seedFile($alice, $storage, false);
        $newCard = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Новая картинка',
            'fields' => new JsonObject([]),
            'imageId' => $newFileId,
        ]);
        self::assertTrue($newCard['success']);

        $capture = new ByteCapture();
        $public = $this->publicImages($storage, $capture);
        $public->emitImage($newFileId, null);
        self::assertSame(200, $capture->statusCode);
        self::assertSame('abcdef', $capture->body);
        $unboundCapture = new ByteCapture();
        $unboundFileId = $this->seedFile($alice, $storage, false);
        $this->publicImages($storage, $unboundCapture)->emitImage($unboundFileId, null);
        self::assertSame(404, $unboundCapture->statusCode);
        $archivedCapture = new ByteCapture();
        $this->publicImages($storage, $archivedCapture)->emitImage($fileId, null);
        self::assertSame(404, $archivedCapture->statusCode);
    }

    /**
     * Публичные картинки typed/выключенных типов/карт/наборов, битых строк и гостевой file 403.
     *
     * @return void
     */
    public function testPublicImagesTypedDisabledAndBrokenReferences(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $storage = new FakeFileStorage();
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $typedFile = $this->seedFile($alice, $storage, false);
        $disabledCardFile = $this->seedFile($alice, $storage, false);
        $disabledSetFile = $this->seedFile($alice, $storage, false);
        $brokenFile = $this->seedFile($alice, $storage, false);
        $typedCard = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter', 'scout'],
            'name' => 'Типизированная',
            'fields' => new JsonObject([
                'might' => 3,
                'agility' => 2,
                'rules' => '<p>x</p>',
                'portrait' => $typedFile,
            ]),
            'imageId' => null,
        ]);
        self::assertTrue($typedCard['success']);
        $capture = new ByteCapture();
        $this->publicImages($storage, $capture)->emitImage($typedFile, null);
        self::assertSame(200, $capture->statusCode);

        $admin = $this->admin();
        $duelRecord = $this->cardManifests()->getByCode('duel');
        $manifestData = $duelRecord->getManifest()->toArray();
        $manifestData['types'][1]['active'] = false;
        $admin->update($duelRecord->getId(), $manifestData);
        $disabledTypeCapture = new ByteCapture();
        $this->publicImages($storage, $disabledTypeCapture)->emitImage($typedFile, null);
        self::assertSame(200, $disabledTypeCapture->statusCode);
        self::assertSame('abcdef', $disabledTypeCapture->body);

        $disabledCard = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Выключенная карта',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>x</p>', 'portrait' => $disabledCardFile]),
            'imageId' => null,
        ]);
        self::assertTrue($disabledCard['success']);
        $this->setActor($alice);
        self::assertTrue($this->dispatch('card.deactivate', ['id' => $disabledCard['data']['id']])['success']);
        $disabledCardCapture = new ByteCapture();
        $this->publicImages($storage, $disabledCardCapture)->emitImage($disabledCardFile, null);
        self::assertSame(404, $disabledCardCapture->statusCode);

        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $disabledSetId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Выкл'])['data']['id'];
        $setImage = $this->dispatch('card.create', [
            'setId' => $disabledSetId,
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка',
            'fields' => new JsonObject([]),
            'imageId' => $disabledSetFile,
        ]);
        self::assertTrue($setImage['success']);
        $this->setActor($alice);
        self::assertTrue($this->dispatch('cardSet.deactivate', ['setId' => $disabledSetId])['success']);
        $disabledSetCapture = new ByteCapture();
        $this->publicImages($storage, $disabledSetCapture)->emitImage($disabledSetFile, null);
        self::assertSame(404, $disabledSetCapture->statusCode);

        $this->gateway()->open(CardDefinitionTable::class)->records()->add([
            'set_id' => $setId,
            'form' => 'typed',
            'types' => ['unknown-type'],
            'name' => 'Битая карта',
            'fields' => [],
            'image_id' => $brokenFile,
            'active' => true,
        ]);
        $brokenCapture = new ByteCapture();
        $this->publicImages($storage, $brokenCapture)->emitImage($brokenFile, null);
        self::assertSame(404, $brokenCapture->statusCode);

        $this->setActor(0);
        $fileRow = $this->gateway()->open(FileTable::class)->records()->getById($typedFile);
        self::assertIsArray($fileRow);
        $publicId = $fileRow['public_id'] ?? null;
        self::assertIsString($publicId);
        $filesPort = $this->application()->getLocator()->get(IFileContainer::class)->get(IFiles::class);
        self::assertInstanceOf(IFiles::class, $filesPort);
        $guestCapture = new ByteCapture();
        (new FileByteService($filesPort, new FakeFileStorage(), $guestCapture->emitter()))->emit($publicId, null);
        self::assertSame(403, $guestCapture->statusCode);
        self::assertSame('', $guestCapture->body);
        self::assertContains('Cache-Control: no-store', $guestCapture->headers);
    }

    /**
     * Курсорный скан находит ссылку за пределами первой страницы наборов и определений.
     *
     * @return void
     */
    public function testPublicImagesCursorPagination(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $store = new FakeFileStorage();
        $fileId = $this->seedFile($alice, $store, false);
        $sets = $this->gateway()->open(CardSetTable::class)->records();
        $rows = [];
        for ($index = 0; $index < 501; ++$index) {
            $rows[] = ['owner_id' => $alice, 'ruleset' => 'dki', 'name' => 'S' . $index];
        }

        $setIds = $sets->addMany($rows);
        $lastSetId = $setIds[500];
        $definitions = $this->gateway()->open(CardDefinitionTable::class)->records();
        $defRows = [];
        for ($index = 0; $index < 501; ++$index) {
            $defRows[] = [
                'set_id' => $lastSetId,
                'form' => 'typed',
                'types' => ['hero'],
                'name' => 'D' . $index,
                'fields' => [],
                'image_id' => null,
            ];
        }

        $defRows[500]['form'] = 'image';
        $defRows[500]['types'] = [];
        $defRows[500]['image_id'] = $fileId;
        $definitions->addMany($defRows);
        $capture = new ByteCapture();
        $this->publicImages($store, $capture)->emitImage($fileId, null);
        self::assertSame(200, $capture->statusCode);
        self::assertSame('abcdef', $capture->body);
    }

    /**
     * HTML-поля санитизируются при записи, старые грязные строки очищаются при чтении,
     * name-only правка выключенной системы с грязным HTML проходит.
     *
     * @return void
     */
    public function testHtmlSanitizeWriteReadAndInactiveNameOnly(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $created = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject([
                'might' => 3,
                'rules' => '<p onclick="evil()">Бой</p><script>bad()</script><a href="javascript:x()">L</a>',
            ]),
            'imageId' => null,
        ]);
        self::assertTrue($created['success']);
        $cardId = $created['data']['id'];
        $storedRules = $created['data']['fields']['rules'];
        self::assertStringContainsString('<p>Бой</p>', $storedRules);
        self::assertStringNotContainsString('onclick', $storedRules);
        self::assertStringNotContainsString('<script', $storedRules);
        self::assertStringNotContainsString('javascript', $storedRules);

        $updated = $this->dispatch('card.update', [
            'id' => $cardId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject([
                'might' => 3,
                'rules' => '<p>Обновлено</p><script>bad()</script>',
            ]),
            'imageId' => null,
        ]);
        self::assertTrue($updated['success']);
        self::assertSame('<p>Обновлено</p>', $updated['data']['fields']['rules']);

        $dirty = '<p onclick="evil()">Грязно</p><script>bad()</script>';
        $this->gateway()->open(CardDefinitionTable::class)->records()->update($cardId, [
            'fields' => ['might' => 3, 'rules' => $dirty],
        ]);
        $this->setActor(0);
        $public = $this->dispatch('card.get', ['id' => $cardId]);
        self::assertTrue($public['success']);
        self::assertStringContainsString('Грязно', $public['data']['fields']['rules']);
        self::assertStringNotContainsString('onclick', $public['data']['fields']['rules']);
        self::assertStringNotContainsString('<script', $public['data']['fields']['rules']);

        $views = $this->application()->getLocator()->get(ICardSetContainer::class)
            ->get(ICardDefinitionViews::class);
        self::assertInstanceOf(ICardDefinitionViews::class, $views);
        $view = $views->findViews([$cardId], true);
        self::assertStringContainsString('Грязно', $view[$cardId]['fields']['rules']);
        self::assertStringNotContainsString('onclick', $view[$cardId]['fields']['rules']);
        self::assertStringNotContainsString('<script', $view[$cardId]['fields']['rules']);

        $admin = $this->admin();
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $admin->setActive($duelId, false);
        $this->setActor($alice);
        $renamed = $this->dispatch('card.update', [
            'id' => $cardId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Только имя',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Грязно</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($renamed['success']);
        self::assertSame('Только имя', $renamed['data']['name']);
        self::assertStringNotContainsString('onclick', $renamed['data']['fields']['rules']);
        $rawStored = $this->gateway()->open(CardDefinitionTable::class)->records()->getById($cardId);
        self::assertIsArray($rawStored);
        self::assertStringContainsString('onclick', $rawStored['fields']['rules']);
    }

    /**
     * Старая грязная HTML-строка в неактивном поле манифеста очищается при публичном чтении.
     *
     * @return void
     */
    public function testInactiveHtmlFieldSanitizedOnPublicRead(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setActor($alice, [CardPermissionKeys::SET_CREATE]);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Дуэль'])['data']['id'];
        $created = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['fighter'],
            'name' => 'Боец',
            'fields' => new JsonObject(['might' => 3, 'rules' => '<p>Бой</p>']),
            'imageId' => null,
        ]);
        self::assertTrue($created['success']);
        $cardId = $created['data']['id'];

        $dirty = '<p onclick="evil()">Старый текст</p><script>bad()</script>';
        $this->gateway()->open(CardDefinitionTable::class)->records()->update($cardId, [
            'fields' => ['might' => 3, 'rules' => $dirty],
        ]);
        $duel = $this->cardManifests()->getByCode('duel');
        $manifest = $duel->getManifest()->toArray();
        foreach ($manifest['types'] as &$type) {
            if ($type['code'] !== 'fighter') {
                continue;
            }

            foreach ($type['fields'] as &$field) {
                if ($field['code'] === 'rules') {
                    $field['active'] = false;
                }
            }
            unset($field);
        }
        unset($type);
        $this->admin()->update($duel->getId(), $manifest);

        $this->setActor(0);
        $public = $this->dispatch('card.get', ['id' => $cardId]);
        self::assertTrue($public['success']);
        $publicRules = $public['data']['fields']['rules'];
        self::assertStringContainsString('Старый текст', $publicRules);
        self::assertStringNotContainsString('onclick', $publicRules);
        self::assertStringNotContainsString('<script', $publicRules);

        $views = $this->application()->getLocator()->get(ICardSetContainer::class)
            ->get(ICardDefinitionViews::class);
        self::assertInstanceOf(ICardDefinitionViews::class, $views);
        $view = $views->findViews([$cardId], true);
        $viewRules = $view[$cardId]['fields']['rules'];
        self::assertStringContainsString('Старый текст', $viewRules);
        self::assertStringNotContainsString('onclick', $viewRules);
        self::assertStringNotContainsString('<script', $viewRules);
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
     * @param FakeFileStorage|null $storage Хранилище.
     * @param bool $archive Архив.
     *
     * @return int Id файла.
     */
    private function seedFile(int $ownerId, ?FakeFileStorage $storage = null, bool $archive = false): int
    {
        $storagePath = 'aa/bb/' . bin2hex(random_bytes(16));
        if ($storage instanceof FakeFileStorage) {
            $storage->addSource('/tmp/source.png', 'abcdef', 'image/png');
            $storage->store('/tmp/source.png', $storagePath);
        }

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
     * Порт наборов.
     *
     * @return ICardSets Порт.
     */
    private function cardSets(): ICardSets
    {
        $sets = $this->application()->getLocator()->get(ICardSetContainer::class)->get(ICardSets::class);
        self::assertInstanceOf(ICardSets::class, $sets);

        return $sets;
    }

    /**
     * Порт определений.
     *
     * @return ICardDefinitions Порт.
     */
    private function definitions(): ICardDefinitions
    {
        $definitions = $this->application()->getLocator()->get(ICardSetContainer::class)
            ->get(ICardDefinitions::class);
        self::assertInstanceOf(ICardDefinitions::class, $definitions);

        return $definitions;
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
     * Актор HTTP; userId 0 — гость без актора.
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
