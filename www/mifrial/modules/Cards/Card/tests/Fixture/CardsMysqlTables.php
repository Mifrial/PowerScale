<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests\Fixture;

use Mifrial\Cards\Card\Schema\CardSchema;
use Mifrial\Cards\CardDeck\Schema\CardDeckSchema;
use Mifrial\Cards\CardRules\Schema\CardRulesSchema;
use Mifrial\Cards\CardSet\Schema\CardSetSchema;
use Mifrial\Cards\CardTable\Schema\CardTableSchema;
use Mifrial\Core\File\Schema\FileSchema;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Tests\Support\TestDatabaseGuard;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use Mifrial\Core\User\Tests\UserMysqlTables;

/**
 * Установка и снос всех таблиц Cards через Schema::getTableClasses().
 */
final class CardsMysqlTables
{
    /**
     * Все 15 таблиц Cards в порядке DDL-зависимостей.
     *
     * @return array<int, class-string<\Mifrial\Core\SmartTable\Table\SmartTableDefinition>> Карты.
     */
    public static function getTableClasses(): array
    {
        return array_merge(
            CardSchema::getTableClasses(),
            CardSetSchema::getTableClasses(),
            CardDeckSchema::getTableClasses(),
            CardTableSchema::getTableClasses(),
            CardRulesSchema::getTableClasses(),
        );
    }

    /**
     * Ставит таблицы user/file и все таблицы Cards.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return void
     */
    public static function install(ISmartTableGateway $smartTableGateway): void
    {
        (new UserSchema(
            $smartTableGateway->open(UserTable::class)->schema(),
            $smartTableGateway->open(UserGroupTable::class)->schema(),
            $smartTableGateway->open(UserGroupMemberTable::class)->schema(),
            $smartTableGateway->open(UserAvatarTable::class)->schema(),
        ))->install();
        (new FileSchema($smartTableGateway->open(FileTable::class)->schema()))->install();
        foreach (self::getTableClasses() as $tableClass) {
            $schema = $smartTableGateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->updateTable();
                continue;
            }

            $schema->createTable();
        }
    }

    /**
     * Сносит таблицы Cards в обратном порядке, затем file и user.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return void
     */
    public static function drop(ISmartTableGateway $smartTableGateway): void
    {
        TestDatabaseGuard::assertTestBootstrap();
        foreach (array_reverse(self::getTableClasses()) as $tableClass) {
            $schema = $smartTableGateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->deleteTable();
            }
        }

        $fileSchema = $smartTableGateway->open(FileTable::class)->schema();
        if ($fileSchema->exists()) {
            $fileSchema->deleteTable();
        }

        UserMysqlTables::drop($smartTableGateway);
    }

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
