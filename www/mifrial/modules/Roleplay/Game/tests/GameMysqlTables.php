<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Tests\Support\TestDatabaseGuard;
use Mifrial\Core\User\Tests\UserMysqlTables;
use Mifrial\Messages\Chat\Table\ChatMemberTable;
use Mifrial\Messages\Chat\Table\ChatMessageTable;
use Mifrial\Messages\Chat\Table\ChatTable;
use Mifrial\Roleplay\Bestiary\Tests\BestiaryMysqlTables;
use Mifrial\Roleplay\Character\Table\CharacterTable;
use Mifrial\Roleplay\Character\Table\CharacterViewerTable;
use Mifrial\Roleplay\Game\Table\GameActionStrikeTable;
use Mifrial\Roleplay\Game\Table\GameActionTable;
use Mifrial\Roleplay\Game\Table\GameActiveEffectTable;
use Mifrial\Roleplay\Game\Table\GameActiveSpellTable;
use Mifrial\Roleplay\Game\Table\GameBattleParticipantTable;
use Mifrial\Roleplay\Game\Table\GameBattleTable;
use Mifrial\Roleplay\Game\Table\GameBestiaryPackTable;
use Mifrial\Roleplay\Game\Table\GameCharacterTable;
use Mifrial\Roleplay\Game\Table\GameCheckTable;
use Mifrial\Roleplay\Game\Table\GameChronicleEntryTable;
use Mifrial\Roleplay\Game\Table\GameCommandTable;
use Mifrial\Roleplay\Game\Table\GameDeliveryTable;
use Mifrial\Roleplay\Game\Table\GameEconomyOperationTable;
use Mifrial\Roleplay\Game\Table\GameInvitationTable;
use Mifrial\Roleplay\Game\Table\GameJoinRequestTable;
use Mifrial\Roleplay\Game\Table\GameMapFolderTable;
use Mifrial\Roleplay\Game\Table\GameMapTable;
use Mifrial\Roleplay\Game\Table\GameMemberTable;
use Mifrial\Roleplay\Game\Table\GameNpcFolderTable;
use Mifrial\Roleplay\Game\Table\GameNpcTable;
use Mifrial\Roleplay\Game\Table\GameNpcTagColorTable;
use Mifrial\Roleplay\Game\Table\GameNpcTagTable;
use Mifrial\Roleplay\Game\Table\GamePieceTable;
use Mifrial\Roleplay\Game\Table\GameProcessTable;
use Mifrial\Roleplay\Game\Table\GameSceneBoardTable;
use Mifrial\Roleplay\Game\Table\GameSceneElementTable;
use Mifrial\Roleplay\Game\Table\GameSceneEnclosureTable;
use Mifrial\Roleplay\Game\Table\GameSceneFogTable;
use Mifrial\Roleplay\Game\Table\GameSceneFolderTable;
use Mifrial\Roleplay\Game\Table\GameSceneTable;
use Mifrial\Roleplay\Game\Table\GameSessionCharacterTable;
use Mifrial\Roleplay\Game\Table\GameSessionTable;
use Mifrial\Roleplay\Game\Table\GameShopPositionTable;
use Mifrial\Roleplay\Game\Table\GameTable;
use Mifrial\Roleplay\Keyword\Table\KeywordTable;
use Mifrial\Roleplay\Mechanic\Table\MechanicTable;
use Mifrial\Roleplay\Rule\Table\RuleRevisionItemTable;
use Mifrial\Roleplay\Rule\Table\RuleRevisionTable;
use Mifrial\Roleplay\Rule\Table\RuleSpaceTable;
use Mifrial\Roleplay\Rule\Table\RuleTable;
use Mifrial\Roleplay\Rule\Table\RuleVersionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceMetaTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneElementTable;
use Mifrial\Roleplay\Scene\Table\SceneEnclosureTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;

/**
 * Снос таблиц Game и зависимых модулей перед DROP character/user.
 */
final class GameMysqlTables
{
    /**
     * Удаляет таблицы Game, Character, Rule, Chat, Bestiary и User, если есть.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return void
     */
    public static function drop(ISmartTableGateway $smartTableGateway): void
    {
        TestDatabaseGuard::assertTestBootstrap();
        $tableClasses = [
            GameDeliveryTable::class,
            GameCheckTable::class,
            GameActionStrikeTable::class,
            GameActionTable::class,
            GameCommandTable::class,
            GameActiveEffectTable::class,
            GameActiveSpellTable::class,
            GamePieceTable::class,
            GameBattleParticipantTable::class,
            GameBattleTable::class,
            GameSceneEnclosureTable::class,
            GameSceneFogTable::class,
            GameSceneElementTable::class,
            GameSceneBoardTable::class,
            GameSceneTable::class,
            GameSceneFolderTable::class,
            GameProcessTable::class,
            GameSessionCharacterTable::class,
            GameSessionTable::class,
            GameNpcTagColorTable::class,
            GameNpcTagTable::class,
            GameBestiaryPackTable::class,
            GameNpcFolderTable::class,
            GameNpcTable::class,
            GameCharacterTable::class,
            GameJoinRequestTable::class,
            GameInvitationTable::class,
            GameEconomyOperationTable::class,
            GameShopPositionTable::class,
            GameChronicleEntryTable::class,
            GameMapTable::class,
            GameMapFolderTable::class,
            GameMemberTable::class,
            GameTable::class,
            SceneEnclosureTable::class,
            SceneElementTable::class,
            SceneBoardTable::class,
            SceneLocationTable::class,
            FileTable::class,
            CharacterViewerTable::class,
            CharacterTable::class,
            RuleSpaceCatalogItemTable::class,
            RuleSpaceRevisionCatalogTable::class,
            RuleSpaceCatalogSectionTable::class,
            RuleSpaceMetaTable::class,
            RuleRevisionItemTable::class,
            RuleRevisionTable::class,
            RuleVersionTable::class,
            RuleSpaceTable::class,
            RuleTable::class,
            MechanicTable::class,
            KeywordTable::class,
            ChatMessageTable::class,
            ChatMemberTable::class,
            ChatTable::class,
        ];
        foreach ($tableClasses as $tableClass) {
            $openedTable = $smartTableGateway->open($tableClass);
            if ($openedTable->schema()->exists()) {
                $openedTable->schema()->deleteTable();
            }
        }

        BestiaryMysqlTables::drop($smartTableGateway);
        UserMysqlTables::drop($smartTableGateway);
    }
}
