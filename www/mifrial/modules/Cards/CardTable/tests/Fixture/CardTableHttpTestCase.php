<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Core\File\Table\FileTable;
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
use Mifrial\Messages\Chat\Schema\ChatSchema;
use Mifrial\Messages\Chat\Table\ChatMemberTable;
use Mifrial\Messages\Chat\Table\ChatMessageTable;
use Mifrial\Messages\Chat\Table\ChatTable;
use Mifrial\Messages\Chat\Tests\ChatMysqlTables;
use PHPUnit\Framework\TestCase;

/**
 * MySQL/HTTP основа тестов карточного стола.
 */
abstract class CardTableHttpTestCase extends TestCase
{
    use MysqlSchemaFixture;

    protected ?IApplication $application = null;

    protected ?IRequestContext $requestContext = null;

    protected ?IUserAccounts $userAccounts = null;

    protected ?ISmartTableGateway $gateway = null;

    /**
     * Имя тестовой БД/фикстуры.
     *
     * @return string Имя.
     */
    abstract protected function databaseName(): string;

    /**
     * Поднимает приложение и таблицы Cards.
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
            ['user', 'file', 'chat', 'chat_member', 'chat_message'],
            array_map(
                static fn (string $tableClass): string => (new $tableClass())->getName(),
                CardsMysqlTables::getTableClasses(),
            ),
        );
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            $this->databaseName(),
            $tables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
                (new ChatSchema(
                    $gateway->open(ChatTable::class)->schema(),
                    $gateway->open(ChatMemberTable::class)->schema(),
                    $gateway->open(ChatMessageTable::class)->schema(),
                ))->install();
            },
        );
    }

    /**
     * Сносит таблицы Chat и Cards.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->gateway instanceof ISmartTableGateway) {
            ChatMysqlTables::drop($this->gateway);
            CardsMysqlTables::drop($this->gateway);
        }
    }

    /**
     * Создаёт dki и duel манифесты.
     *
     * @return void
     */
    protected function seedManifests(): void
    {
        $manifests = $this->cardManifests();
        $manifests->ensureManifest($manifests->validateManifest(DkiManifest::data()));
        $manifests->ensureManifest($manifests->validateManifest(DuelManifest::data()));
    }

    /**
     * Добавляет учётку.
     *
     * @param string $login Логин.
     *
     * @return int Id.
     */
    protected function addUser(string $login): int
    {
        return $this->userAccounts()->addFromInput(['login' => $login, 'name' => $login]);
    }

    /**
     * Устанавливает актора HTTP.
     *
     * @param int $userId Id или 0.
     * @param array<int, string> $keys Ключи.
     * @param bool $bypass Обход.
     *
     * @return void
     */
    protected function setActor(int $userId, array $keys = [], bool $bypass = false): void
    {
        $context = $this->requestContext();
        if ($userId === 0) {
            $context->setActor(null);

            return;
        }

        $context->setActor(new \Mifrial\Core\Kernel\Dto\RequestActor($userId, $keys, $bypass));
    }

    /**
     * Даёт актору все ключи Cards.
     *
     * @param int $userId Id.
     *
     * @return void
     */
    protected function setCardsActor(int $userId): void
    {
        $this->setActor($userId, [
            CardPermissionKeys::SET_CREATE,
            CardPermissionKeys::DECK_CREATE,
            CardPermissionKeys::TABLE_CREATE,
        ]);
    }

    /**
     * Вызывает действие.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    protected function dispatch(string $action, mixed $payload): array
    {
        return $this->application()->dispatch($action, $payload)->toArray();
    }

    /**
     * Создаёт типизированную карту.
     *
     * @param int $setId Набор.
     * @param array<int, string> $types Типы.
     * @param string $name Имя.
     * @param array<string, mixed> $fields Поля.
     *
     * @return int Id.
     */
    protected function createTypedCard(int $setId, array $types, string $name, array $fields): int
    {
        $card = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => $types,
            'name' => $name,
            'fields' => new \Mifrial\Core\Kernel\Value\JsonObject($fields),
            'imageId' => null,
        ]);
        self::assertTrue($card['success'], json_encode($card, JSON_UNESCAPED_UNICODE) ?: 'card.create failed');

        return $card['data']['id'];
    }

    /**
     * Создаёт набор и DKI героя/стену + колоду.
     *
     * @return array{setId: int, heroId: int, wallId: int, deckId: int} Id.
     */
    protected function seedDkiDeck(): array
    {
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI'])['data']['id'];
        $heroId = $this->createTypedCard($setId, ['hero'], 'Некромант', [
            'hp' => 18,
            'attack_base' => 2,
            'mana_max' => 6,
            'leadership_max' => 5,
            'abilities' => '<p>Сила</p>',
            'xp' => '<p>0</p>',
        ]);
        $wallId = $this->createTypedCard($setId, ['wall'], 'Стена', [
            'wall' => 2,
            'description' => '<p>Стена</p>',
        ]);
        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Колода',
        ])['data']['id'];
        $entriesResult = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $heroId, 'count' => 1],
                ['definitionId' => $wallId, 'count' => 4],
            ],
        ]);
        self::assertTrue($entriesResult['success'], json_encode($entriesResult, JSON_UNESCAPED_UNICODE) ?: 'updateEntries failed');

        return ['setId' => $setId, 'heroId' => $heroId, 'wallId' => $wallId, 'deckId' => $deckId];
    }

    /**
     * Добавляет активный или архивный файл картинки.
     *
     * @param int $ownerId Владелец.
     * @param bool $archive Архивный.
     *
     * @return int Внутренний id.
     */
    protected function seedFile(int $ownerId, bool $archive = false): int
    {
        return $this->gateway()->open(FileTable::class)->records()->add([
            'public_id' => bin2hex(random_bytes(16)),
            'owner_id' => $ownerId,
            'original_name' => 'card.png',
            'mime' => 'image/png',
            'size' => 6,
            'sha256' => hash('sha256', 'abcdef'),
            'storage_path' => 'aa/bb/' . bin2hex(random_bytes(16)),
            'width' => 10,
            'height' => 10,
            'is_archived' => $archive,
            'is_derived' => false,
            'archived_at' => $archive ? DateTime::fromUnix(1) : null,
        ]);
    }

    /**
     * Создаёт и запускает DKI-стол на двух занятых стульях.
     *
     * @param int $alice Id хоста.
     * @param int $bob Id второго игрока.
     * @param bool $withTableGraveyard Добавить табличное кладбище в манифест.
     *
     * @return array<string, mixed> Id и detail.
     */
    protected function createRunningDkiTable(int $alice, int $bob, bool $withTableGraveyard = false): array
    {
        $this->seedManifests();
        if ($withTableGraveyard) {
            $dki = $this->cardManifests()->getByCode('dki');
            $manifest = $dki->getManifest()->toArray();
            $manifest['modes'][0]['zones'][] = [
                'code' => 'table_graveyard',
                'title' => 'Общее кладбище',
                'scope' => 'table',
                'kind' => 'graveyard',
                'visibility' => 'public',
                'ownerOnly' => false,
                'starting' => ['source' => 'none'],
            ];
            $this->admin()->update($dki->getId(), $manifest);
        }

        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол инструментов',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => 2,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat2, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 3,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $data['deckId'], 'expectedVersion' => 4,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 5,
        ]);
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 6]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');

        return [
            'tableId' => $tableId,
            'seat1' => $seat1,
            'seat2' => $seat2,
            'data' => $data,
            'detail' => $started['data'],
        ];
    }

    /**
     * Создаёт и запускает хот-сит DKI-стол на 2–6 стульях с деками и сетапом всех стульев.
     *
     * @param int $hostId Id хоста.
     * @param int $seatCount Число стульев.
     * @param bool $withSharedDeck Добавить табличную общую колоду с двумя картами.
     *
     * @return array<string, mixed> Контекст: tableId, seats, data, secondDeckId, detail.
     */
    protected function createRunningHotSeatDkiTable(
        int $hostId,
        int $seatCount = 3,
        bool $withSharedDeck = false,
    ): array {
        $this->seedManifests();
        if ($withSharedDeck) {
            $dki = $this->cardManifests()->getByCode('dki');
            $manifest = $dki->getManifest()->toArray();
            $manifest['modes'][0]['zones'][] = [
                'code' => 'shared_deck',
                'title' => 'Общая колода',
                'scope' => 'table',
                'kind' => 'deck',
                'visibility' => 'public',
                'ownerOnly' => false,
                'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
            ];
            $this->admin()->update($dki->getId(), $manifest);
        }

        $this->setCardsActor($hostId);
        $deckData = $this->seedDkiDeck();
        $secondDeckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Вторая колода',
        ])['data']['id'];
        $entries = $this->dispatch('cardDeck.updateEntries', [
            'id' => $secondDeckId,
            'entries' => [
                ['definitionId' => $deckData['heroId'], 'count' => 1],
                ['definitionId' => $deckData['wallId'], 'count' => 4],
            ],
        ]);
        self::assertTrue($entries['success'], json_encode($entries, JSON_UNESCAPED_UNICODE) ?: '');

        $seatInputs = [];
        for ($index = 0; $index < $seatCount; $index++) {
            $seatInputs[] = new JsonObject([]);
        }

        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Хот-сит стол',
            'seats' => $seatInputs,
            'hotSeat' => true,
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seatIds = array_map(static fn (array $seat): int => $seat['id'], $created['data']['seats']);
        $version = $created['data']['table']['version'];

        foreach ($seatIds as $index => $seatId) {
            $deckId = $index % 2 === 0 ? $deckData['deckId'] : $secondDeckId;
            $deckResult = $this->dispatch('cardTable.setSeatDeck', [
                'id' => $tableId,
                'seatId' => $seatId,
                'deckId' => $deckId,
                'expectedVersion' => $version,
            ]);
            self::assertTrue($deckResult['success'], json_encode($deckResult, JSON_UNESCAPED_UNICODE) ?: '');
            $version = $deckResult['data']['table']['version'];
            $setupResult = $this->dispatch('cardTable.setSeatSetup', [
                'id' => $tableId,
                'seatId' => $seatId,
                'zones' => [
                    ['zoneCode' => 'hero', 'definitionIds' => [$deckData['heroId']]],
                ],
                'expectedVersion' => $version,
            ]);
            self::assertTrue($setupResult['success'], json_encode($setupResult, JSON_UNESCAPED_UNICODE) ?: '');
            $version = $setupResult['data']['table']['version'];
        }

        if ($withSharedDeck) {
            $tableSetup = $this->dispatch('cardTable.setTableSetup', [
                'id' => $tableId,
                'zones' => [
                    ['zoneCode' => 'shared_deck', 'definitionIds' => [$deckData['wallId'], $deckData['heroId']]],
                ],
                'expectedVersion' => $version,
            ]);
            self::assertTrue($tableSetup['success'], json_encode($tableSetup, JSON_UNESCAPED_UNICODE) ?: '');
            $version = $tableSetup['data']['table']['version'];
        }

        $started = $this->dispatch('cardTable.start', [
            'id' => $tableId,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');

        return [
            'tableId' => $tableId,
            'seats' => $seatIds,
            'data' => $deckData,
            'secondDeckId' => $secondDeckId,
            'detail' => $started['data'],
        ];
    }

    /**
     * Создаёт и запускает duel-стол с одним типом карты и портретом.
     *
     * @param int $alice Id хоста.
     * @param int $bob Id второго игрока.
     * @param int $portraitId Активный файл портрета.
     *
     * @return array<string, mixed> Id и detail.
     */
    protected function createRunningDuelTable(int $alice, int $bob, int $portraitId): array
    {
        $this->seedManifests();
        $this->setCardsActor($alice);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $fighterId = $this->createTypedCard($setId, ['fighter'], 'Боец', [
            'might' => 3,
            'rules' => '<p>Бой</p>',
            'portrait' => $portraitId,
        ]);
        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Дуэль',
        ])['data']['id'];
        $entries = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId, 'entries' => [['definitionId' => $fighterId, 'count' => 4]],
        ]);
        self::assertTrue($entries['success'], json_encode($entries, JSON_UNESCAPED_UNICODE) ?: '');
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Дуэльный стол',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $deckId, 'expectedVersion' => 2,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $deckId, 'expectedVersion' => 3,
        ]);
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 4]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');

        return [
            'tableId' => $tableId,
            'seat1' => $seat1,
            'seat2' => $seat2,
            'fighterId' => $fighterId,
            'detail' => $started['data'],
        ];
    }

    /**
     * Приложение.
     *
     * @return IApplication Приложение.
     */
    protected function application(): IApplication
    {
        self::assertInstanceOf(IApplication::class, $this->application);

        return $this->application;
    }

    /**
     * Контекст запроса.
     *
     * @return IRequestContext Контекст.
     */
    protected function requestContext(): IRequestContext
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);

        return $this->requestContext;
    }

    /**
     * Учётки.
     *
     * @return IUserAccounts Порт.
     */
    protected function userAccounts(): IUserAccounts
    {
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);

        return $this->userAccounts;
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    protected function gateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->gateway);

        return $this->gateway;
    }

    /**
     * Соединение.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    protected function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->application()->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
    }

    /**
     * Манифесты.
     *
     * @return IRuleSetManifests Порт.
     */
    protected function cardManifests(): IRuleSetManifests
    {
        $manifests = $this->application()->getLocator()->get(ICardContainer::class)->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);

        return $manifests;
    }

    /**
     * Админ манифестов.
     *
     * @return ICardRulesetAdmin Порт.
     */
    protected function admin(): ICardRulesetAdmin
    {
        $admin = $this->application()->getLocator()->get(ICardContainer::class)->get(ICardRulesetAdmin::class);
        self::assertInstanceOf(ICardRulesetAdmin::class, $admin);

        return $admin;
    }

    /**
     * Поднимает приложение.
     *
     * @return void
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 5));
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
