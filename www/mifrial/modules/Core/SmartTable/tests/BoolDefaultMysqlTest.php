<?php

declare(strict_types=1);

namespace Mifrial\Core\SmartTable\Tests;

use Illuminate\Database\Schema\Blueprint;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Fixture\BoolDefaultProbeTable;
use PHPUnit\Framework\TestCase;

final class BoolDefaultMysqlTest extends TestCase
{
    private ?ISmartTableGateway $gateway = null;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    /**
     * Подключается к MySQL или skip и сносит фикстуру.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectPorts();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for SmartTable tests');
        }

        $this->dropFixtureTable();
    }

    /**
     * Удаляет фикстуру.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->dropFixtureTable();
    }

    /**
     * createTable создаёт DEFAULT 1/0, raw-вставка без active получает true, add без ключа — default.
     *
     * @return void
     */
    public function testCreateAndAddUseBoolSqlDefault(): void
    {
        $opened = $this->gateway()->open(BoolDefaultProbeTable::class);
        $opened->schema()->createTable();
        $columns = $this->columns();
        self::assertNotNull($columns['active']);
        self::assertSame('1', $columns['active']['COLUMN_DEFAULT']);
        self::assertSame('NO', $columns['active']['IS_NULLABLE']);
        self::assertSame('0', $columns['disabled']['COLUMN_DEFAULT']);

        $rawConnection = $this->connection()->illuminateConnection();
        $rawConnection->table('st_bool_default')->insert(['title' => 'raw']);
        $rawRow = $rawConnection->table('st_bool_default')->where('title', 'raw')->first();
        self::assertNotNull($rawRow);
        self::assertSame(1, (int) $rawRow->active);
        self::assertSame(0, (int) $rawRow->disabled);

        $rowId = $opened->records()->add(['title' => 'smart']);
        $row = $opened->records()->getById($rowId);
        self::assertNotNull($row);
        self::assertTrue($row['active']);
        self::assertFalse($row['disabled']);
    }

    /**
     * updateTable на старой таблице со строкой добавляет колонки с DEFAULT 1/0 и заполняет строку true.
     *
     * @return void
     */
    public function testUpdateTableAddsDefaultForExistingRow(): void
    {
        $rawConnection = $this->connection()->illuminateConnection();
        $rawConnection->getSchemaBuilder()->create('st_bool_default', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('title');
        });
        $rawConnection->table('st_bool_default')->insert(['title' => 'old']);
        $opened = $this->gateway()->open(BoolDefaultProbeTable::class);
        $opened->schema()->updateTable();
        $opened->schema()->updateTable();

        $columns = $this->columns();
        self::assertSame('1', $columns['active']['COLUMN_DEFAULT']);
        self::assertSame('0', $columns['disabled']['COLUMN_DEFAULT']);
        $row = $opened->records()->getById(1);
        self::assertNotNull($row);
        self::assertTrue($row['active']);
        self::assertFalse($row['disabled']);
        $index = $rawConnection->select(
            'select column_name from information_schema.statistics'
            . ' where table_schema = database() and table_name = ? and index_name = ?',
            ['st_bool_default', 'st_bool_default_active_idx'],
        );
        self::assertCount(1, $index);
    }

    /**
     * Колонки фикстуры по имени.
     *
     * @return array<string, array<string, mixed>> Колонки.
     */
    private function columns(): array
    {
        $rows = $this->connection()->illuminateConnection()->select(
            'select column_name as COLUMN_NAME, is_nullable as IS_NULLABLE, column_default as COLUMN_DEFAULT'
            . ' from information_schema.columns where table_schema = database() and table_name = ?',
            ['st_bool_default'],
        );
        $columns = [];
        foreach ($rows as $row) {
            $name = is_string($row->COLUMN_NAME ?? null) ? $row->COLUMN_NAME : '';
            if ($name !== '') {
                $columns[$name] = (array) $row;
            }
        }

        return $columns;
    }

    /**
     * Удаляет таблицу фикстуры.
     *
     * @return void
     */
    private function dropFixtureTable(): void
    {
        if (!$this->databaseConnection instanceof IlluminateDatabaseConnection) {
            return;
        }

        $schema = $this->databaseConnection->illuminateConnection()->getSchemaBuilder();
        if ($schema->hasTable('st_bool_default')) {
            $schema->drop('st_bool_default');
        }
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
        $this->gateway = $gateway;
        $connection = $container->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
        $this->databaseConnection = $connection;
    }

    /**
     * Шлюз после setUp.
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
     * Соединение после setUp.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    private function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
    }
}
