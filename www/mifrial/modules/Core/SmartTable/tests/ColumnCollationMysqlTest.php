<?php

declare(strict_types=1);

namespace Mifrial\Core\SmartTable\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Fixture\CollationProbeTable;
use PHPUnit\Framework\TestCase;

final class ColumnCollationMysqlTest extends TestCase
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
     * Колонка с коллацией получает utf8mb4_bin, соседняя остаётся ci.
     *
     * @return void
     */
    public function testVarcharColumnGetsBinaryCollation(): void
    {
        $this->gateway()->open(CollationProbeTable::class)->schema()->createTable();

        $columns = $this->columns();
        self::assertSame('utf8mb4_bin', $columns['page_key']['COLLATION_NAME']);
        self::assertNotSame('utf8mb4_bin', $columns['label']['COLLATION_NAME']);
    }

    /**
     * Binary unique и getUnique различают регистр, ci-колонка — нет.
     *
     * @return void
     */
    public function testUniqueAndGetUniqueRespectColumnCollation(): void
    {
        $opened = $this->gateway()->open(CollationProbeTable::class);
        $opened->schema()->createTable();
        $records = $opened->records();

        $records->add(['page_key' => 'CardTable', 'label' => 'one']);
        $records->add(['page_key' => 'cardtable', 'label' => 'two']);

        $upper = $records->getUnique(ListQuery::fromOptions([
            'filter' => ['page_key' => 'CardTable'],
            'limit' => 1,
        ]));
        self::assertIsArray($upper);
        self::assertSame('one', $upper['label']);

        $lower = $records->getUnique(ListQuery::fromOptions([
            'filter' => ['page_key' => 'cardtable'],
            'limit' => 1,
        ]));
        self::assertIsArray($lower);
        self::assertSame('two', $lower['label']);

        self::assertNull($records->getUnique(ListQuery::fromOptions([
            'filter' => ['page_key' => 'CARDTABLE'],
            'limit' => 1,
        ])));

        try {
            $records->add(['page_key' => 'CardTable', 'label' => 'three']);
            self::fail('exact duplicate must fail');
        } catch (UniqueConstraintException $exception) {
            self::assertSame('UNIQUE_CONSTRAINT', $exception->getErrorCode());
        }

        try {
            $records->add(['page_key' => 'other', 'label' => 'ONE']);
            self::fail('ci duplicate must fail');
        } catch (UniqueConstraintException $exception) {
            self::assertSame('UNIQUE_CONSTRAINT', $exception->getErrorCode());
        }
    }

    /**
     * Колонки фикстуры по имени.
     *
     * @return array<string, array<string, mixed>> Колонки.
     */
    private function columns(): array
    {
        $rows = $this->connection()->illuminateConnection()->select(
            'select column_name as COLUMN_NAME, collation_name as COLLATION_NAME'
            . ' from information_schema.columns where table_schema = database() and table_name = ?',
            ['st_collation_probe'],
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
        if ($schema->hasTable('st_collation_probe')) {
            $schema->drop('st_collation_probe');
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
