<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Tests\Fixture\CardsFixtureData;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use PHPUnit\Framework\TestCase;

final class CardDefinitionJsonMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    private ?ISmartTableGateway $smartTableGateway = null;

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
            'cards_json',
            $sentinelTables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
            },
        );
    }

    /**
     * Пустая карта полей пишется как {}, читается как [] и снова пишется как {}.
     *
     * @return void
     */
    public function testEmptyFieldsMapRoundtrip(): void
    {
        [$setId] = $this->createSet();
        $records = $this->gateway()->open(CardDefinitionTable::class)->records();
        $id = $records->add([
            'set_id' => $setId,
            'form' => 'typed',
            'types' => ['hero'],
            'name' => 'Пустая карта',
            'fields' => [],
        ]);
        self::assertSame('{}', $this->rawColumn($id, 'fields'));
        $row = $records->getById($id);
        self::assertIsArray($row);
        self::assertSame([], $row['fields']);

        $records->update($id, ['fields' => []]);
        self::assertSame('{}', $this->rawColumn($id, 'fields'));
        $again = $records->getById($id);
        self::assertIsArray($again);
        self::assertSame([], $again['fields']);
    }

    /**
     * Непустая карта полей сохраняет ключи, значения и сырой JSON-объект.
     *
     * @return void
     */
    public function testNonEmptyFieldsMapRoundtrip(): void
    {
        [$setId] = $this->createSet();
        $records = $this->gateway()->open(CardDefinitionTable::class)->records();
        $fields = ['hp' => 18, 'tags' => ['нежить'], 'meta' => ['level' => ['value' => 2]]];
        $id = $records->add([
            'set_id' => $setId,
            'form' => 'typed',
            'types' => ['hero'],
            'name' => 'Некромант',
            'fields' => $fields,
        ]);
        $raw = $this->rawColumn($id, 'fields');
        self::assertStringStartsWith('{', $raw);
        self::assertEquals($fields, json_decode($raw, true));
        $row = $records->getById($id);
        self::assertIsArray($row);
        self::assertEquals($fields, $row['fields']);
    }

    /**
     * Не-объект в fields отвергается SmartTable.
     *
     * @return void
     */
    public function testNonObjectFieldsRejected(): void
    {
        [$setId] = $this->createSet();
        $records = $this->gateway()->open(CardDefinitionTable::class)->records();
        foreach ([['a', 'b'], 'not-a-map', 42, [1 => 'x']] as $badFields) {
            try {
                $records->add([
                    'set_id' => $setId,
                    'form' => 'typed',
                    'types' => ['hero'],
                    'name' => 'Битая карта',
                    'fields' => $badFields,
                ]);
                self::fail('Non-object fields must fail');
            } catch (FieldInvalidException $exception) {
                self::assertSame('FIELD_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * types — JSON-список, form=image с types=[] и fields={} сохраняется.
     *
     * @return void
     */
    public function testTypesListAndImageDefinition(): void
    {
        [$setId, $fileId] = $this->createSet();
        $records = $this->gateway()->open(CardDefinitionTable::class)->records();
        $multiId = $records->add([
            'set_id' => $setId,
            'form' => 'typed',
            'types' => ['artifact', 'creature'],
            'name' => 'Голем',
            'fields' => ['attack' => '3'],
        ]);
        self::assertSame(['artifact', 'creature'], json_decode($this->rawColumn($multiId, 'types'), true));
        $multi = $records->getById($multiId);
        self::assertIsArray($multi);
        self::assertSame(['artifact', 'creature'], $multi['types']);

        $imageId = $records->add([
            'set_id' => $setId,
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка',
            'fields' => [],
            'image_id' => $fileId,
        ]);
        self::assertSame('[]', $this->rawColumn($imageId, 'types'));
        self::assertSame('{}', $this->rawColumn($imageId, 'fields'));
        $image = $records->getById($imageId);
        self::assertIsArray($image);
        self::assertSame('image', $image['form']);
        self::assertSame([], $image['types']);
        self::assertSame([], $image['fields']);
        self::assertSame($fileId, $image['image_id']);
    }

    /**
     * card_override.value не принимает null, валидное значение без null проходит.
     *
     * @return void
     */
    public function testOverrideValueRejectsNull(): void
    {
        $gateway = $this->gateway();
        $owner = CardsFixtureData::seedOwnerAndFile($gateway);
        $ids = CardsFixtureData::seed($gateway, $owner['ownerId'], $owner['fileId']);
        $overrides = $gateway->open(CardOverrideTable::class)->records();

        try {
            $overrides->add([
                'instance_id' => $ids['dkiCardInstanceId'],
                'field' => 'null_field',
                'value' => null,
                'until' => 'turn',
            ]);
            self::fail('Null override value must fail');
        } catch (FieldRequiredException $exception) {
            self::assertSame('FIELD_REQUIRED', $exception->getErrorCode());
        }

        $overrideId = $overrides->add([
            'instance_id' => $ids['dkiCardInstanceId'],
            'field' => 'defense',
            'value' => ['bonus' => 1],
            'until' => 'permanent',
        ]);
        $row = $overrides->getById($overrideId);
        self::assertIsArray($row);
        self::assertSame(['bonus' => 1], $row['value']);
        self::assertSame('permanent', $row['until']);
    }

    /**
     * Создаёт владельца, файл и набор.
     *
     * @return array{0: int, 1: int} Id набора и файла.
     */
    private function createSet(): array
    {
        $gateway = $this->gateway();
        $owner = CardsFixtureData::seedOwnerAndFile($gateway);
        $setId = $gateway->open(CardSetTable::class)->records()->add([
            'owner_id' => $owner['ownerId'],
            'ruleset' => 'dki',
            'name' => 'Набор',
        ]);

        return [$setId, $owner['fileId']];
    }

    /**
     * Сырое значение JSON-колонки.
     *
     * @param int $definitionId Id определения.
     * @param string $column Колонка.
     *
     * @return string Сырое значение.
     */
    private function rawColumn(int $definitionId, string $column): string
    {
        $value = $this->connection()->illuminateConnection()
            ->table('card_definition')
            ->where('id', $definitionId)
            ->value($column);
        self::assertIsString($value);

        return $value;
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
