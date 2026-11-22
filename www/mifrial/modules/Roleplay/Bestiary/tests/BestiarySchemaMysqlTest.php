<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTagTable;
use PHPUnit\Framework\TestCase;

/**
 * Физическая схема bestiary_creature ставится без FK на Game.
 */
final class BestiarySchemaMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    /**
     * MySQL или skip; ставит схему бестиария.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectPorts();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Bestiary tests');
        }

        $connection = $this->databaseConnection;
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->prepareMysql(
            $connection,
            'bestiary',
            ['user', 'bestiary_creature', 'bestiary_creature_tag'],
            static function () use ($gateway): void {
                (new UserSchema(
                    $gateway->open(UserTable::class)->schema(),
                    $gateway->open(UserGroupTable::class)->schema(),
                    $gateway->open(UserGroupMemberTable::class)->schema(),
                    $gateway->open(UserAvatarTable::class)->schema(),
                ))->install();
                foreach ([BestiaryCreatureTable::class, BestiaryCreatureTagTable::class] as $tableClass) {
                    $schema = $gateway->open($tableClass)->schema();
                    if (!$schema->exists()) {
                        $schema->createTable();
                    }
                }
            },
            ['bestiary_creature', 'bestiary_creature_tag'],
        );
    }

    /**
     * Колонки происхождения nullable, внешних ключей на игру нет.
     *
     * @return void
     */
    public function testInstalledTableHasNoGameForeignKey(): void
    {
        $connection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        $columns = [];
        foreach ($connection->illuminateConnection()->select('SHOW COLUMNS FROM bestiary_creature') as $row) {
            $columns[(string) $row->Field] = (string) $row->Null;
        }

        self::assertArrayHasKey('version', $columns);
        self::assertSame('NO', $columns['version']);
        self::assertSame('YES', $columns['game_id']);
        self::assertSame('YES', $columns['owner_id']);
        self::assertSame('YES', $columns['source_creature_id']);

        $create = $connection->illuminateConnection()->select('SHOW CREATE TABLE bestiary_creature');
        $ddl = (string) ($create[0]->{'Create Table'} ?? '');
        self::assertStringNotContainsString('REFERENCES `game`', $ddl);
        self::assertStringNotContainsString('REFERENCES game', $ddl);
    }

    /**
     * Подключает порты тестового приложения.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $smartTableContainer = $application->getLocator()->get(ISmartTableContainer::class);
        $gateway = $smartTableContainer->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->smartTableGateway = $gateway;
        $connection = $smartTableContainer->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
        $this->databaseConnection = $connection;
    }
}
