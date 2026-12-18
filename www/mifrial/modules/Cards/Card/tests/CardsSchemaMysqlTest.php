<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Illuminate\Database\Schema\Blueprint;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\CardsFixtureData;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Cards\CardRules\Table\CardGuideSectionTable;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardTableSeatTable;
use Mifrial\Cards\CardTable\Table\CardTableSetupTable;
use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Table\CardZoneTable;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\User\Table\UserTable;
use PHPUnit\Framework\TestCase;

final class CardsSchemaMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    /**
     * MySQL или skip; ставит все 15 таблиц Cards и зависимости user/file.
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
        $gateway = $this->gateway();
        $sentinelTables = array_merge(
            ['user', 'file'],
            array_map(
                static fn (string $tableClass): string => (new $tableClass())->getName(),
                CardsMysqlTables::getTableClasses(),
            ),
        );
        $this->prepareMysql(
            $connection,
            'cards_schema',
            $sentinelTables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
            },
        );
    }

    /**
     * Создаются все 15 таблиц, повторный updateTable идемпотентен.
     *
     * @return void
     */
    public function testAllFifteenTablesInstalledAndIdempotent(): void
    {
        $gateway = $this->gateway();
        $tableClasses = CardsMysqlTables::getTableClasses();
        self::assertCount(15, $tableClasses);
        foreach ($tableClasses as $tableClass) {
            self::assertTrue($gateway->open($tableClass)->schema()->exists(), $tableClass);
        }

        CardsMysqlTables::install($gateway);
        foreach ($tableClasses as $tableClass) {
            self::assertTrue($gateway->open($tableClass)->schema()->exists(), $tableClass);
        }
    }

    /**
     * Фикстуры dki и duel вставляются, multi-types и image сохраняются.
     *
     * @return void
     */
    public function testFixtureRowsOnTwoRulesets(): void
    {
        $ids = $this->seedFixture();
        $gateway = $this->gateway();
        self::assertCount(2, $gateway->open(CardRulesetTable::class)->records()->getList(ListQuery::fromOptions(['limit' => 10]))->rows());
        self::assertSame(
            ['enchantment', 'wall'],
            $gateway->open(CardDefinitionTable::class)->records()->getById($ids['dkiWallDefinitionId'])['types'],
        );
        $image = $gateway->open(CardDefinitionTable::class)->records()->getById($ids['duelImageDefinitionId']);
        self::assertSame('image', $image['form']);
        self::assertSame([], $image['types']);
        self::assertSame([], $image['fields']);
        self::assertSame($ids['fileId'] ?? 0, $image['image_id']);
        $guide = $gateway->open(CardGuideSectionTable::class)->records()->getById($ids['dkiGuideId']);
        self::assertNotNull($guide);
        self::assertTrue($guide['active']);
        self::assertNotNull($gateway->open(CardTableDeliveryTable::class)->records()->getById($ids['dkiDeliveryId']));
    }

    /**
     * Старая таблица card_guide_section (7 колонок) со строкой получает active=true по SQL DEFAULT.
     *
     * @return void
     */
    public function testGuideMigrationAddsActiveDefaultForOldRow(): void
    {
        $gateway = $this->gateway();
        $raw = $this->connection()->illuminateConnection();
        $schemaBuilder = $raw->getSchemaBuilder();
        $schemaBuilder->dropIfExists('card_guide_section');
        $schemaBuilder->create('card_guide_section', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('ruleset', 64);
            $table->integer('position')->default(0);
            $table->string('title');
            $table->longText('html');
            $table->integer('created_at');
            $table->integer('updated_at');
        });
        $raw->table('card_guide_section')->insert([
            'ruleset' => 'dki',
            'position' => 1,
            'title' => 'Старый раздел',
            'html' => '<p>Старый текст</p>',
            'created_at' => 1,
            'updated_at' => 1,
        ]);

        CardsMysqlTables::install($gateway);
        CardsMysqlTables::install($gateway);

        $columns = [];
        foreach ($raw->select(
            'select column_name as name, is_nullable as nullable, column_default as default_value,'
            . ' column_type as column_type'
            . ' from information_schema.columns where table_schema = database()'
            . ' and table_name = ?',
            ['card_guide_section'],
        ) as $row) {
            $columns[(string) $row->name] = (array) $row;
        }
        self::assertArrayHasKey('active', $columns);
        self::assertSame('NO', $columns['active']['nullable']);
        self::assertSame('1', $columns['active']['default_value']);
        self::assertStringStartsWith('tinyint', strtolower((string) $columns['active']['column_type']));
        $indexes = $raw->select(
            'select index_name as name from information_schema.statistics'
            . ' where table_schema = database() and table_name = ?',
            ['card_guide_section'],
        );
        self::assertContains('card_guide_section_active_idx', array_map(static fn (object $row): string => (string) $row->name, $indexes));

        $old = $gateway->open(CardGuideSectionTable::class)->records()->getById(1);
        self::assertNotNull($old);
        self::assertTrue($old['active']);
        $raw->table('card_guide_section')->insert([
            'ruleset' => 'dki',
            'position' => 2,
            'title' => 'Raw раздел',
            'html' => '<p>Текст</p>',
            'created_at' => 1,
            'updated_at' => 1,
        ]);
        $rawRow = $gateway->open(CardGuideSectionTable::class)->records()->getById(2);
        self::assertNotNull($rawRow);
        self::assertTrue($rawRow['active']);
    }

    /**
     * Старая card_table без hot_seat получает колонку TINYINT(1) NOT NULL DEFAULT 0;
     * старая и raw-строка читаются как обычные столы.
     *
     * @return void
     */
    public function testCardTableMigrationAddsHotSeatDefaultForOldRow(): void
    {
        $gateway = $this->gateway();
        $raw = $this->connection()->illuminateConnection();
        CardsMysqlTables::drop($gateway);
        $userOpened = $gateway->open(UserTable::class);
        $userOpened->schema()->createTable();
        $legacyHostId = $userOpened->records()->add(['login' => 'legacy-owner', 'name' => 'Legacy Owner']);
        $raw->getSchemaBuilder()->create('card_table', static function (Blueprint $table): void {
            $table->integer('id', true, false);
            $table->integer('host_id');
            $table->string('ruleset', 64);
            $table->string('mode', 64);
            $table->string('name');
            $table->string('status', 32)->default('preparing');
            $table->integer('chat_id')->nullable();
            $table->integer('version')->default(1);
            $table->integer('turn_seat_id')->nullable();
            $table->integer('round')->default(0);
            $table->string('phase', 64)->default('');
            $table->integer('created_at');
            $table->integer('updated_at');
        });
        $raw->table('card_table')->insert([
            'host_id' => $legacyHostId,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Старый стол',
            'status' => 'preparing',
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => null,
            'round' => 0,
            'phase' => '',
            'created_at' => 1,
            'updated_at' => 1,
        ]);

        CardsMysqlTables::install($gateway);
        CardsMysqlTables::install($gateway);

        $columns = [];
        foreach ($raw->select(
            'select column_name as name, is_nullable as nullable, column_default as default_value,'
            . ' column_type as column_type from information_schema.columns'
            . ' where table_schema = database() and table_name = ?',
            ['card_table'],
        ) as $row) {
            $columns[(string) $row->name] = (array) $row;
        }
        self::assertArrayHasKey('hot_seat', $columns);
        self::assertSame('NO', $columns['hot_seat']['nullable']);
        self::assertSame('0', $columns['hot_seat']['default_value']);
        self::assertStringStartsWith('tinyint', strtolower((string) $columns['hot_seat']['column_type']));

        $opened = $gateway->open(CardTableTable::class);
        $repository = new CardTableRepository($opened->records(), $opened->conditionalRecords());
        self::assertFalse($repository->getById(1)->isHotSeat());

        $raw->table('card_table')->insert([
            'host_id' => $legacyHostId,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Raw стол',
            'status' => 'preparing',
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => null,
            'round' => 0,
            'phase' => '',
            'created_at' => 1,
            'updated_at' => 1,
        ]);
        self::assertFalse($repository->getById(2)->isHotSeat());
    }

    /**
     * Уникальности составных ключей держат дубли.
     *
     * @return void
     */
    public function testUniqueKeysRejectDuplicates(): void
    {
        $ids = $this->seedFixture();
        $gateway = $this->gateway();
        $this->expectUnique(static function () use ($gateway): void {
            $gateway->open(CardRulesetTable::class)->records()->add([
                'code' => 'dki',
                'manifest' => ['code' => 'dki'],
                'active' => true,
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardDeckEntryTable::class)->records()->add([
                'deck_id' => $ids['dkiDeckId'],
                'definition_id' => $ids['dkiHeroDefinitionId'],
                'count' => 1,
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardTableSetupTable::class)->records()->add([
                'table_id' => $ids['dkiTableId'],
                'seat_id' => $ids['dkiSeatId'],
                'scope_key' => 'seat:' . $ids['dkiSeatId'],
                'zone_code' => 'hero',
                'definition_id' => $ids['dkiHeroDefinitionId'],
                'position' => 0,
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardZoneTable::class)->records()->add([
                'table_id' => $ids['dkiTableId'],
                'scope_key' => 'table',
                'code' => 'stack',
                'position' => 2,
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardCounterTable::class)->records()->add([
                'table_id' => $ids['dkiTableId'],
                'target_type' => 'card',
                'target_id' => $ids['dkiCardInstanceId'],
                'type' => 'reaction',
                'count' => 3,
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardOverrideTable::class)->records()->add([
                'instance_id' => $ids['dkiCardInstanceId'],
                'field' => 'attack',
                'value' => 5,
                'until' => 'round',
            ]);
        });
        $this->expectUnique(static function () use ($gateway, $ids): void {
            $gateway->open(CardLinkTable::class)->records()->add([
                'table_id' => $ids['dkiTableId'],
                'parent_instance_id' => $ids['dkiCardInstanceId'],
                'child_instance_id' => $ids['dkiTokenInstanceId'],
                'kind' => 'attach',
                'position' => 1,
            ]);
        });

        $seats = $gateway->open(CardTableSeatTable::class)->records();
        $seats->add(['table_id' => $ids['dkiTableId'], 'position' => 3, 'reserved_user_id' => $ids['ownerId']]);
        $this->expectUnique(static function () use ($seats, $ids): void {
            $seats->add(['table_id' => $ids['dkiTableId'], 'position' => 4, 'reserved_user_id' => $ids['ownerId']]);
        });
        $this->expectUnique(static function () use ($seats, $ids): void {
            $seats->add(['table_id' => $ids['dkiTableId'], 'position' => 5, 'user_id' => $ids['ownerId']]);
        });
        $this->expectUnique(static function () use ($seats, $ids): void {
            $seats->add(['table_id' => $ids['dkiTableId'], 'position' => 1]);
        });
    }

    /**
     * setNull, cascade и restrict у ссылок Cards.
     *
     * @return void
     */
    public function testReferencesSetNullCascadeAndRestrict(): void
    {
        $ids = $this->seedFixture();
        $gateway = $this->gateway();

        try {
            $gateway->open(CardDefinitionTable::class)->records()->delete($ids['dkiWallDefinitionId']);
            self::fail('Restrict reference must reject delete');
        } catch (ReferenceConstraintException $exception) {
            self::assertSame('REFERENCE_CONSTRAINT', $exception->getErrorCode());
        }

        $gateway->open(FileTable::class)->records()->delete($ids['fileId']);
        self::assertNull(
            $gateway->open(CardDefinitionTable::class)->records()->getById($ids['duelImageDefinitionId'])['image_id'],
        );

        $gateway->open(CardDeckTable::class)->records()->delete($ids['dkiDeckId']);
        $entries = $gateway->open(CardDeckEntryTable::class)->records()->getList(ListQuery::fromOptions([
            'filter' => ['deck_id' => $ids['dkiDeckId']],
            'limit' => 10,
        ]));
        self::assertCount(0, $entries->rows());
        self::assertNull($gateway->open(CardTableSeatTable::class)->records()->getById($ids['dkiSeatId'])['deck_id']);

        $gateway->open(CardInstanceTable::class)->records()->delete($ids['dkiCardInstanceId']);
        self::assertNull(
            $gateway->open(CardInstanceTable::class)->records()->getById($ids['dkiTokenInstanceId'])['source_instance_id'],
        );
        self::assertNull($gateway->open(CardOverrideTable::class)->records()->getById($ids['dkiOverrideId']));
        self::assertNull($gateway->open(CardLinkTable::class)->records()->getById($ids['dkiLinkId']));

        $gateway->open(CardTableTable::class)->records()->delete($ids['duelTableId']);
        self::assertNull($gateway->open(CardTableSeatTable::class)->records()->getById($ids['duelSeatId']));
        self::assertNull($gateway->open(CardInstanceTable::class)->records()->getById($ids['duelInstanceId']));
        self::assertNull($gateway->open(CardCounterTable::class)->records()->getById($ids['duelCounterId']));
    }

    /**
     * Снос таблиц в обратном порядке проходит без ошибок FK.
     *
     * @return void
     */
    public function testDropTablesInReverseOrder(): void
    {
        $gateway = $this->gateway();
        $this->seedFixture();
        CardsMysqlTables::drop($gateway);
        foreach (CardsMysqlTables::getTableClasses() as $tableClass) {
            self::assertFalse($gateway->open($tableClass)->schema()->exists(), $tableClass);
        }
    }

    /**
     * Сеет владельца, файл и доменные строки.
     *
     * @return array<string, int> Идентификаторы.
     */
    private function seedFixture(): array
    {
        $gateway = $this->gateway();
        $owner = CardsFixtureData::seedOwnerAndFile($gateway);
        $ids = CardsFixtureData::seed($gateway, $owner['ownerId'], $owner['fileId']);

        return array_merge($ids, $owner);
    }

    /**
     * Ожидает UNIQUE_CONSTRAINT.
     *
     * @param callable(): void $action Действие.
     *
     * @return void
     */
    private function expectUnique(callable $action): void
    {
        try {
            $action();
            self::fail('Unique constraint must reject duplicate');
        } catch (UniqueConstraintException $exception) {
            self::assertSame('UNIQUE_CONSTRAINT', $exception->getErrorCode());
        }
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway;
    }

    /**
     * Тестовое соединение.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    private function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
    }

    /**
     * Поднимает порты приложения.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $container = $application->getLocator()->get(ISmartTableContainer::class);
        $gateway = $container->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->smartTableGateway = $gateway;
        $connection = $container->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
        $this->databaseConnection = $connection;
    }
}
