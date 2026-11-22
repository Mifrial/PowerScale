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
use Mifrial\Roleplay\Bestiary\Schema\BestiarySchema;
use PHPUnit\Framework\TestCase;

/**
 * Четыре карты паков бестиария ставятся в MySQL без FK на Game.
 */
final class BestiaryPackSchemaMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    /**
     * MySQL или skip; ставит все карты бестиария.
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
            ['user', 'bestiary_creature', 'bestiary_pack'],
            static function () use ($gateway): void {
                (new UserSchema(
                    $gateway->open(UserTable::class)->schema(),
                    $gateway->open(UserGroupTable::class)->schema(),
                    $gateway->open(UserGroupMemberTable::class)->schema(),
                    $gateway->open(UserAvatarTable::class)->schema(),
                ))->install();
                foreach (BestiarySchema::getTableClasses() as $tableClass) {
                    $schema = $gateway->open($tableClass)->schema();
                    if (!$schema->exists()) {
                        $schema->createTable();
                    }
                }
            },
            ['bestiary_creature', 'bestiary_pack', 'bestiary_pack_section', 'bestiary_pack_variation',
                'bestiary_pack_creature'],
        );
    }

    /**
     * Все четыре таблицы паков существуют после setup.
     *
     * @return void
     */
    public function testPackTablesAreInstalled(): void
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        foreach (array_slice(BestiarySchema::getTableClasses(), 2) as $tableClass) {
            self::assertTrue($gateway->open($tableClass)->schema()->exists());
        }
    }

    /**
     * Подключает порты для фикстуры.
     *
     * @return void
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
