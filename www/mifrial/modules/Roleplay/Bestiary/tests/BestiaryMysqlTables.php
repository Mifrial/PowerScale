<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Tests\Support\TestDatabaseGuard;
use Mifrial\Roleplay\Bestiary\Schema\BestiarySchema;

/**
 * Снос таблиц Bestiary до DROP user (FK).
 */
final class BestiaryMysqlTables
{
    /**
     * Удаляет таблицы Bestiary в порядке, обратном созданию.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return void
     */
    public static function drop(ISmartTableGateway $smartTableGateway): void
    {
        TestDatabaseGuard::assertTestBootstrap();
        $tableClasses = array_reverse(BestiarySchema::getTableClasses());
        foreach ($tableClasses as $tableClass) {
            $openedTable = $smartTableGateway->open($tableClass);
            if ($openedTable->schema()->exists()) {
                $openedTable->schema()->deleteTable();
            }
        }
    }
}
