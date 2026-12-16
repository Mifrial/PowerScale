<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Cache\Interface\Container\ICacheContainer;
use Mifrial\Core\Cache\Interface\Service\ICacheStore;
use Mifrial\Core\File\Schema\FileSchema;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaRegistry;
use Mifrial\Core\SmartTable\Tests\Support\MysqlTableCleaner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use Mifrial\Messages\Chat\Schema\ChatSchema;
use Mifrial\Messages\Chat\Table\ChatMemberTable;
use Mifrial\Messages\Chat\Table\ChatMessageTable;
use Mifrial\Messages\Chat\Table\ChatTable;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Schema\CharacterSchema;
use Mifrial\Roleplay\Character\Table\CharacterTable;
use Mifrial\Roleplay\Character\Table\CharacterViewerTable;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameMemberships;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Schema\GameActionSchema;
use Mifrial\Roleplay\Game\Schema\GameActiveEffectSchema;
use Mifrial\Roleplay\Game\Schema\GameActiveSpellSchema;
use Mifrial\Roleplay\Game\Schema\GameAdmissionSchema;
use Mifrial\Roleplay\Game\Schema\GameBattleSchema;
use Mifrial\Roleplay\Game\Schema\GameBestiaryPackSchema;
use Mifrial\Roleplay\Game\Schema\GameCheckSchema;
use Mifrial\Roleplay\Game\Schema\GameChronicleSchema;
use Mifrial\Roleplay\Game\Schema\GameCommandSchema;
use Mifrial\Roleplay\Game\Schema\GameDeliverySchema;
use Mifrial\Roleplay\Game\Schema\GameEconomySchema;
use Mifrial\Roleplay\Game\Schema\GameMapFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameMapSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcTagColorSchema;
use Mifrial\Roleplay\Game\Schema\GameNpcTagSchema;
use Mifrial\Roleplay\Game\Schema\GameProcessSchema;
use Mifrial\Roleplay\Game\Schema\GameSceneFolderSchema;
use Mifrial\Roleplay\Game\Schema\GameSceneSchema;
use Mifrial\Roleplay\Game\Schema\GameSchema;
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
use Mifrial\Roleplay\Game\Table\GameSceneFogTable;
use Mifrial\Roleplay\Game\Table\GameSceneEnclosureTable;
use Mifrial\Roleplay\Game\Table\GameSceneFolderTable;
use Mifrial\Roleplay\Game\Table\GameSceneTable;
use Mifrial\Roleplay\Game\Table\GameSessionCharacterTable;
use Mifrial\Roleplay\Game\Table\GameSessionTable;
use Mifrial\Roleplay\Game\Table\GameShopPositionTable;
use Mifrial\Roleplay\Game\Table\GameTable;
use Mifrial\Roleplay\Keyword\Schema\KeywordSchema;
use Mifrial\Roleplay\Keyword\Table\KeywordTable;
use Mifrial\Roleplay\Mechanic\Schema\MechanicSchema;
use Mifrial\Roleplay\Mechanic\Table\MechanicTable;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Schema\RuleSchema;
use Mifrial\Roleplay\Rule\Table\RuleRevisionItemTable;
use Mifrial\Roleplay\Rule\Table\RuleRevisionTable;
use Mifrial\Roleplay\Rule\Table\RuleSpaceTable;
use Mifrial\Roleplay\Rule\Table\RuleTable;
use Mifrial\Roleplay\Rule\Table\RuleVersionTable;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Schema\RuleSpaceSchema;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceMetaTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;
use PHPUnit\Framework\TestCase;

/**
 * MySQL: мир с ревизией и таблица game.
 */
trait GameMysqlFixture
{
    private ?IApplication $application = null;

    private ?IGames $games = null;

    private ?IGameMemberships $memberships = null;

    private ?ICharacters $characters = null;

    private ?IRuleSpaces $ruleSpaces = null;

    private ?IUserAccounts $userAccounts = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    private ?ICacheStore $cacheStore = null;

    protected int $ownerUserId = 0;

    /**
     * Готовит MySQL: схема один раз, данные на каждый тест.
     *
     * @return void
     */
    protected function connectGameMysql(): void
    {
        try {
            $this->bootGameApplication();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Game tests');
        }

        $databaseConnection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $databaseConnection);
        MysqlSchemaRegistry::ensure(
            $databaseConnection,
            'game',
            [
                'user',
                'file',
                'chat',
                'keyword',
                'mechanic',
                'rule',
                'rule_space',
                'character',
                'game',
                'game_battle_participant',
                'game_piece',
            ],
            function (): void {
                $this->installGameSchema();
            },
        );
        // ID мира входит в ключ кэша правил, поэтому rule_space сбрасывается всегда.
        MysqlTableCleaner::truncateAll($databaseConnection, ['rule_space']);
        $this->flushRuleSliceCache();
        $this->ownerUserId = $this->gameUserAccounts()->addFromInput([
            'login' => 'owner',
            'name' => 'Owner',
        ]);
    }

    /**
     * Снимает таблицы.
     *
     * @return void
     */
    protected function dropGameTables(): void
    {
        if (!$this->smartTableGateway instanceof ISmartTableGateway) {
            return;
        }

        GameMysqlTables::drop($this->smartTableGateway);
    }

    /**
     * Мир с ревизией 1.
     *
     * @param string $code Код.
     *
     * @return RuleSpaceRecord Мир.
     */
    protected function addWorldWithRevision(string $code): RuleSpaceRecord
    {
        $world = $this->gameRuleSpaces()->add($code, 'World', $this->ownerUserId, '');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('ability', 'Human', '', [], [], [], 'needs_work')),
        ]);

        return $world;
    }

    /**
     * Добавляет недостающую оплату ходового ресурса способностям состава.
     *
     * @param array<int, RuleCommitEntry> $entries Состав.
     *
     * @return array<int, RuleCommitEntry> Состав с оплатой.
     */
    protected function withTurnResourceCosts(array $entries): array
    {
        $turnResourceCode = $this->turnResourceCodeOf($entries);
        if ($turnResourceCode === null) {
            return $entries;
        }

        $result = [];
        foreach ($entries as $entry) {
            $result[] = $this->withTurnResourceCost($entry, $turnResourceCode);
        }

        return $result;
    }

    /**
     * Находит код ходового ресурса в составе.
     *
     * @param array<int, RuleCommitEntry> $entries Состав.
     *
     * @return string|null Код или null.
     */
    private function turnResourceCodeOf(array $entries): ?string
    {
        foreach ($entries as $entry) {
            $body = $entry->getBody();
            if ($body === null || $body->getType() !== 'resource') {
                continue;
            }

            if (($body->getSpec()['auto_add'] ?? false) === true) {
                return (string) $entry->getCode();
            }
        }

        return null;
    }

    /**
     * Добавляет оплату ходового ресурса одной способности.
     *
     * @param RuleCommitEntry $entry Пункт.
     * @param string $turnResourceCode Код ходового ресурса.
     *
     * @return RuleCommitEntry Пункт с оплатой.
     */
    private function withTurnResourceCost(RuleCommitEntry $entry, string $turnResourceCode): RuleCommitEntry
    {
        $body = $entry->getBody();
        if ($body === null || $body->getType() !== 'ability') {
            return $entry;
        }

        $spec = $body->getSpec();
        $type = $spec['type'] ?? null;
        if ($type !== 'action' && $type !== 'spell') {
            return $entry;
        }

        $components = $spec['action_components'] ?? [];
        if (!is_array($components)) {
            $components = [];
        }

        foreach ($components as $component) {
            if (is_array($component) && $this->hasEnoughTurnCost($component, $turnResourceCode)) {
                return $entry;
            }
        }

        $components[] = [
            'type' => 'resource',
            'resource_code' => $turnResourceCode,
            'amount' => 1,
        ];
        $spec['action_components'] = $components;
        $code = (string) $entry->getCode();

        return RuleCommitEntry::put($code, new RuleVersionBody(
            $body->getType(),
            $body->getName(),
            $body->getDescription(),
            $spec,
            $body->getKeywordIds(),
            $body->getMechanics(),
            $body->getContentStatus(),
            $body->getContentNote(),
        ), $entry->isActive());
    }

    /**
     * Хватает ли оплаты ходового ресурса в компоненте.
     *
     * @param array<string|int, mixed> $component Компонент.
     * @param string $turnResourceCode Код ходового ресурса.
     *
     * @return bool true, если оплата не меньше одного.
     */
    private function hasEnoughTurnCost(array $component, string $turnResourceCode): bool
    {
        if (($component['resource_code'] ?? null) !== $turnResourceCode) {
            return false;
        }

        $amount = $component['amount'] ?? null;
        if (is_int($amount) || is_float($amount)) {
            return $amount >= 1;
        }

        if (!is_array($amount)) {
            return false;
        }

        if (isset($amount['base']) && is_numeric($amount['base'])) {
            return (float) $amount['base'] >= 1;
        }

        if (($amount['type'] ?? null) === 'chosen') {
            return true;
        }

        return ($amount['type'] ?? null) === 'turn' && is_numeric($amount['count'] ?? null)
            && (float) $amount['count'] >= 1;
    }

    /**
     * Фасад игр.
     *
     * @return IGames Фасад.
     */
    protected function gameFacade(): IGames
    {
        self::assertInstanceOf(IGames::class, $this->games);

        return $this->games;
    }

    /**
     * Фасад строки персонажа.
     *
     * @return IGameMemberships Фасад.
     */
    protected function membershipFacade(): IGameMemberships
    {
        self::assertInstanceOf(IGameMemberships::class, $this->memberships);

        return $this->memberships;
    }

    /**
     * Фасад персонажа.
     *
     * @return ICharacters Фасад.
     */
    protected function characterFacade(): ICharacters
    {
        self::assertInstanceOf(ICharacters::class, $this->characters);

        return $this->characters;
    }

    /**
     * Приложение.
     *
     * @return IApplication Приложение.
     */
    protected function gameApplication(): IApplication
    {
        self::assertInstanceOf(IApplication::class, $this->application);

        return $this->application;
    }

    /**
     * Учётки.
     *
     * @return IUserAccounts Фасад.
     */
    protected function gameUserAccounts(): IUserAccounts
    {
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);

        return $this->userAccounts;
    }

    /**
     * Миры.
     *
     * @return IRuleSpaces Фасад.
     */
    protected function gameRuleSpaces(): IRuleSpaces
    {
        self::assertInstanceOf(IRuleSpaces::class, $this->ruleSpaces);

        return $this->ruleSpaces;
    }

    /**
     * boot и ping.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function bootGameApplication(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        $locator = $application->getLocator();
        $games = $locator->get(IGameContainer::class)->get(IGames::class);
        self::assertInstanceOf(IGames::class, $games);
        $this->games = $games;
        $memberships = $locator->get(IGameContainer::class)->get(IGameMemberships::class);
        self::assertInstanceOf(IGameMemberships::class, $memberships);
        $this->memberships = $memberships;
        $characters = $locator->get(ICharacterContainer::class)->get(ICharacters::class);
        self::assertInstanceOf(ICharacters::class, $characters);
        $this->characters = $characters;
        $ruleSpaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
        self::assertInstanceOf(IRuleSpaces::class, $ruleSpaces);
        $this->ruleSpaces = $ruleSpaces;
        $smartTableContainer = $locator->get(ISmartTableContainer::class);
        $smartTableGateway = $smartTableContainer->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $smartTableGateway);
        $this->smartTableGateway = $smartTableGateway;
        $databaseConnection = $smartTableContainer->get(IDatabaseConnection::class);
        if (!$databaseConnection instanceof IlluminateDatabaseConnection) {
            TestCase::markTestSkipped('test connection is not Illuminate');
        }

        $databaseConnection->ping();
        $this->databaseConnection = $databaseConnection;
        $cacheStore = $locator->get(ICacheContainer::class)->get(ICacheStore::class);
        self::assertInstanceOf(ICacheStore::class, $cacheStore);
        $this->cacheStore = $cacheStore;
        $userAccounts = $locator->get(IUserContainer::class)->get(IUserAccounts::class);
        self::assertInstanceOf(IUserAccounts::class, $userAccounts);
        $this->userAccounts = $userAccounts;
    }

    /**
     * Ставит схему Game один раз.
     *
     * @return void
     */
    private function installGameSchema(): void
    {
        $this->dropGameTables();
        $this->installGameSchemas();
    }

    /**
     * Схемы до game.
     *
     * @return void
     */
    private function installGameSchemas(): void
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        (new UserSchema(
            $gateway->open(UserTable::class)->schema(),
            $gateway->open(UserGroupTable::class)->schema(),
            $gateway->open(UserGroupMemberTable::class)->schema(),
            $gateway->open(UserAvatarTable::class)->schema(),
        ))->install();
        (new FileSchema($gateway->open(FileTable::class)->schema()))->install();
        (new ChatSchema(
            $gateway->open(ChatTable::class)->schema(),
            $gateway->open(ChatMemberTable::class)->schema(),
            $gateway->open(ChatMessageTable::class)->schema(),
        ))->install();
        (new KeywordSchema($gateway->open(KeywordTable::class)->schema()))->install();
        (new MechanicSchema($gateway->open(MechanicTable::class)->schema()))->install();
        (new RuleSchema(
            $gateway->open(RuleTable::class)->schema(),
            $gateway->open(RuleSpaceTable::class)->schema(),
            $gateway->open(RuleVersionTable::class)->schema(),
            $gateway->open(RuleRevisionTable::class)->schema(),
            $gateway->open(RuleRevisionItemTable::class)->schema(),
        ))->install();
        (new RuleSpaceSchema(
            $gateway->open(RuleSpaceMetaTable::class)->schema(),
            $gateway->open(RuleSpaceCatalogSectionTable::class)->schema(),
            $gateway->open(RuleSpaceCatalogItemTable::class)->schema(),
            $gateway->open(RuleSpaceRevisionCatalogTable::class)->schema(),
        ))->install();
        (new CharacterSchema(
            $gateway->open(CharacterTable::class)->schema(),
            $gateway->open(CharacterViewerTable::class)->schema(),
        ))->install();
        (new GameSchema(
            $gateway->open(GameTable::class)->schema(),
            $gateway->open(GameMemberTable::class)->schema(),
            $gateway->open(GameCharacterTable::class)->schema(),
            $gateway->open(GameNpcTable::class)->schema(),
            $gateway->open(GameSessionTable::class)->schema(),
            $gateway->open(GameSessionCharacterTable::class)->schema(),
        ))->install();
        (new GameNpcTagColorSchema($gateway->open(GameNpcTagColorTable::class)->schema()))->install();
        (new GameNpcTagSchema($gateway->open(GameNpcTagTable::class)->schema()))->install();
        (new GameNpcFolderSchema($gateway->open(GameNpcFolderTable::class)->schema()))->install();
        (new GameSceneFolderSchema($gateway->open(GameSceneFolderTable::class)->schema()))->install();
        (new GameMapSchema($gateway->open(GameMapTable::class)->schema()))->install();
        (new GameMapFolderSchema($gateway->open(GameMapFolderTable::class)->schema()))->install();
        (new GameBestiaryPackSchema($gateway->open(GameBestiaryPackTable::class)->schema()))->install();
        (new GameAdmissionSchema(
            $gateway->open(GameInvitationTable::class)->schema(),
            $gateway->open(GameJoinRequestTable::class)->schema(),
        ))->install();
        (new GameChronicleSchema(
            $gateway->open(GameChronicleEntryTable::class)->schema(),
        ))->install();
        (new GameEconomySchema(
            $gateway->open(GameShopPositionTable::class)->schema(),
            $gateway->open(GameEconomyOperationTable::class)->schema(),
        ))->install();
        (new GameCheckSchema(
            $gateway->open(GameCheckTable::class)->schema(),
        ))->install();
        (new GameActionSchema(
            $gateway->open(GameActionTable::class)->schema(),
            $gateway->open(GameActionStrikeTable::class)->schema(),
        ))->install();
        (new GameCommandSchema(
            $gateway->open(GameCommandTable::class)->schema(),
        ))->install();
        (new GameDeliverySchema(
            $gateway->open(GameDeliveryTable::class)->schema(),
        ))->install();
        (new GameProcessSchema(
            $gateway->open(GameProcessTable::class)->schema(),
        ))->install();
        (new GameSceneSchema(
            $gateway->open(GameSceneTable::class)->schema(),
            $gateway->open(GameSceneBoardTable::class)->schema(),
            $gateway->open(GameSceneElementTable::class)->schema(),
            $gateway->open(GameSceneEnclosureTable::class)->schema(),
            $gateway->open(GamePieceTable::class)->schema(),
            $gateway->open(GameSceneFogTable::class)->schema(),
        ))->install();
        (new GameBattleSchema(
            $gateway->open(GameBattleTable::class)->schema(),
            $gateway->open(GameBattleParticipantTable::class)->schema(),
        ))->install();
        (new GameActiveSpellSchema(
            $gateway->open(GameActiveSpellTable::class)->schema(),
        ))->install();
        (new GameActiveEffectSchema(
            $gateway->open(GameActiveEffectTable::class)->schema(),
        ))->install();
    }

    /**
     * Сбрасывает кэш срезов.
     *
     * @return void
     */
    private function flushRuleSliceCache(): void
    {
        if (!$this->cacheStore instanceof ICacheStore || !$this->cacheStore->isUsable()) {
            return;
        }

        $cacheKeys = [];
        for ($spaceId = 1; $spaceId <= 30; ++$spaceId) {
            for ($revision = 1; $revision <= 10; ++$revision) {
                $cacheKeys[] = 'vs:rule:' . $spaceId . ':' . $revision;
            }
        }

        $this->cacheStore->deleteKeys($cacheKeys);
    }

    /**
     * Число команд источника.
     *
     * @param string $source Источник.
     *
     * @return int Число.
     */
    protected function countCommands(string $source): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $count = 0;
        foreach ($gateway->open(GameCommandTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows() as $row) {
            if (is_array($row) && ($row['source'] ?? null) === $source) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Число действий вида.
     *
     * @param string $kind Вид действия.
     *
     * @return int Число.
     */
    protected function countActions(string $kind): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $count = 0;
        foreach ($gateway->open(GameActionTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows() as $row) {
            if (is_array($row) && ($row['kind'] ?? null) === $kind) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Число открытых действий вида.
     *
     * @param string $kind Вид действия.
     *
     * @return int Число.
     */
    protected function countOpenActions(string $kind): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $count = 0;
        foreach ($gateway->open(GameActionTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows() as $row) {
            if (is_array($row) && ($row['kind'] ?? null) === $kind && ($row['open'] ?? null) === true) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Конверт объявления одиночного удара из плоского выбора.
     *
     * @param array<string, mixed> $attack Плоский выбор.
     *
     * @return array<string, mixed> Действие.
     */
    protected function strikeEnvelope(array $attack): array
    {
        $context = [
            'strikes' => [[
                'itemInventoryId' => $attack['itemInventoryId'] ?? null,
                'itemRuleCode' => $attack['itemRuleCode'] ?? null,
                'profileType' => $attack['profileType'] ?? null,
                'profileIndex' => $attack['profileIndex'] ?? null,
                'target' => $attack['defender'] ?? null,
                ...(array_key_exists('ammunitionInventoryId', $attack)
                    ? ['ammunitionInventoryId' => $attack['ammunitionInventoryId']]
                    : []),
                ...(array_key_exists('instanceIndex', $attack)
                    ? ['instanceIndex' => $attack['instanceIndex']]
                    : []),
                ...(array_key_exists('conditions', $attack)
                    ? ['conditions' => $attack['conditions']]
                    : []),
                ...(array_key_exists('modifiers', $attack)
                    ? ['modifiers' => $attack['modifiers']]
                    : []),
            ]],
        ];
        if (array_key_exists('chosenAmounts', $attack)) {
            $context['chosenAmounts'] = $attack['chosenAmounts'];
        }

        if (array_key_exists('processRuleCode', $attack)) {
            $context['processRuleCode'] = $attack['processRuleCode'];
        }

        if (array_key_exists('processStepCode', $attack)) {
            $context['processStepCode'] = $attack['processStepCode'];
        }

        if (array_key_exists('maneuverRuleCode', $attack)) {
            $context['maneuverRuleCode'] = $attack['maneuverRuleCode'];
        }

        if (array_key_exists('spellCast', $attack)) {
            $context['spellCast'] = $attack['spellCast'];
        }

        return [
            'phase' => 'declare',
            'kind' => 'strike',
            'code' => $attack['actionRuleCode'] ?? null,
            'actor' => $attack['attacker'] ?? null,
            'context' => $context,
        ];
    }

    /**
     * Конверт объявления широкого удара из плоского выбора.
     *
     * @param array<string, mixed> $attack Плоский выбор.
     *
     * @return array<string, mixed> Действие.
     */
    protected function wideStrikeEnvelope(array $attack): array
    {
        $strikes = [];
        foreach ($attack['targets'] as $target) {
            $strikes[] = [
                'itemInventoryId' => $attack['itemInventoryId'] ?? null,
                'itemRuleCode' => $attack['itemRuleCode'] ?? null,
                'profileType' => $attack['profileType'] ?? null,
                'profileIndex' => $attack['profileIndex'] ?? null,
                'target' => $target,
                ...(array_key_exists('ammunitionInventoryId', $attack)
                    ? ['ammunitionInventoryId' => $attack['ammunitionInventoryId']]
                    : []),
                ...(array_key_exists('instanceIndex', $attack)
                    ? ['instanceIndex' => $attack['instanceIndex']]
                    : []),
                ...(array_key_exists('conditions', $attack)
                    ? ['conditions' => $attack['conditions']]
                    : []),
                ...(array_key_exists('modifiers', $attack)
                    ? ['modifiers' => $attack['modifiers']]
                    : []),
            ];
        }

        $context = ['strikes' => $strikes];
        if (array_key_exists('chosenAmounts', $attack)) {
            $context['chosenAmounts'] = $attack['chosenAmounts'];
        }

        if (array_key_exists('processRuleCode', $attack)) {
            $context['processRuleCode'] = $attack['processRuleCode'];
        }

        if (array_key_exists('processStepCode', $attack)) {
            $context['processStepCode'] = $attack['processStepCode'];
        }

        if (array_key_exists('maneuverRuleCode', $attack)) {
            $context['maneuverRuleCode'] = $attack['maneuverRuleCode'];
        }

        if (array_key_exists('spellCast', $attack)) {
            $context['spellCast'] = $attack['spellCast'];
        }

        return [
            'phase' => 'declare',
            'kind' => 'strike',
            'code' => $attack['actionRuleCode'] ?? null,
            'actor' => $attack['attacker'] ?? null,
            'context' => $context,
        ];
    }

    /**
     * Конверт ответа одиночного удара.
     *
     * @param array<string, mixed> $defense Плоская защита.
     * @param int $expectedSheetVersion Версия листа.
     *
     * @return array<string, mixed> Действие.
     */
    protected function strikeDefenseEnvelope(array $defense, int $expectedSheetVersion): array
    {
        return [
            'phase' => 'respond',
            'kind' => 'strike',
            'context' => ['defenses' => [['expectedSheetVersion' => $expectedSheetVersion] + $defense]],
        ];
    }

    /**
     * Конверт ответа широкого удара.
     *
     * @param array<string, mixed> $defense Тело `defenses`.
     *
     * @return array<string, mixed> Действие.
     */
    protected function wideDefenseEnvelope(array $defense): array
    {
        return [
            'phase' => 'respond',
            'kind' => 'strike',
            'context' => $defense,
        ];
    }

    /**
     * Конверт карточки действия из плоского тела.
     *
     * @param array<string, mixed> $body Плоское тело.
     *
     * @return array<string, mixed> Действие.
     */
    protected function actionEnvelope(array $body): array
    {
        $context = [
            'expectedSheetVersion' => $body['expectedSheetVersion'],
            'followUpTargetKey' => $body['followUpTargetKey'],
        ];
        if (array_key_exists('chosenAmounts', $body)) {
            $context['chosenAmounts'] = $body['chosenAmounts'];
        }

        if (array_key_exists('stateParameters', $body)) {
            $context['stateParameters'] = $body['stateParameters'];
        }

        if (array_key_exists('processRuleCode', $body)) {
            $context['processRuleCode'] = $body['processRuleCode'];
        }

        if (array_key_exists('processStepCode', $body)) {
            $context['processStepCode'] = $body['processStepCode'];
        }

        return [
            'phase' => 'declare',
            'kind' => 'action',
            'code' => $body['actionRuleCode'],
            'actor' => $body['actor'],
            'context' => $context,
        ];
    }

    /**
     * Конверт раны из плоского тела.
     *
     * @param array<string, mixed> $body Плоское тело.
     *
     * @return array<string, mixed> Действие.
     */
    protected function woundEnvelope(array $body): array
    {
        return [
            'phase' => 'declare',
            'kind' => 'wound',
            'code' => $body['actionRuleCode'],
            'actor' => ['type' => $body['actor']['kind'], 'id' => $body['actor']['id']],
            'context' => [
                'operation' => $body['operation'],
                'target' => $body['target'],
                'stateId' => $body['stateId'],
                'expectedSheetVersion' => $body['expectedSheetVersion'],
            ],
        ];
    }

    /**
     * Число строк ударов.
     *
     * @return int Число.
     */
    protected function countActionStrikes(): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return count($gateway->open(GameActionStrikeTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows());
    }
}
