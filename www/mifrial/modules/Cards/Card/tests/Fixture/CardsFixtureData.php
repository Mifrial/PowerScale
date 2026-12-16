<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests\Fixture;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Cards\CardRules\Table\CardGuideSectionTable;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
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
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\User\Table\UserTable;

/**
 * Минимальные строки домена Cards на двух системах правил (dki и duel).
 */
final class CardsFixtureData
{
    /**
     * Создаёт владельца и файл для FK-полей фикстур.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return array{ownerId: int, fileId: int} Идентификаторы.
     */
    public static function seedOwnerAndFile(ISmartTableGateway $smartTableGateway): array
    {
        $ownerId = $smartTableGateway->open(UserTable::class)->records()->add([
            'login' => 'cards-owner',
            'name' => 'Cards Owner',
        ]);
        $fileId = $smartTableGateway->open(FileTable::class)->records()->add([
            'public_id' => str_repeat('c', 32),
            'owner_id' => $ownerId,
            'original_name' => 'card.png',
            'mime' => 'image/png',
            'size' => 100,
            'sha256' => str_repeat('d', 64),
            'storage_path' => 'cards/card.png',
        ]);

        return ['ownerId' => $ownerId, 'fileId' => $fileId];
    }

    /**
     * Вставляет минимальные строки домена по двум системам правил.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     * @param int $ownerId Владелец наборов/колод/столов.
     * @param int $fileId Файл для card_definition.image_id.
     *
     * @return array<string, int> Идентификаторы созданных строк.
     */
    public static function seed(ISmartTableGateway $smartTableGateway, int $ownerId, int $fileId): array
    {
        $validator = new RuleSetManifestValidator();
        $dkiManifest = $validator->validateManifest(DkiManifest::data())->toArray();
        $duelManifest = $validator->validateManifest(DuelManifest::data())->toArray();
        self::add($smartTableGateway, CardRulesetTable::class, [
            'code' => 'dki',
            'manifest' => $dkiManifest,
            'active' => true,
        ]);
        self::add($smartTableGateway, CardRulesetTable::class, [
            'code' => 'duel',
            'manifest' => $duelManifest,
            'active' => true,
        ]);

        $dkiSetId = self::add($smartTableGateway, CardSetTable::class, [
            'owner_id' => $ownerId,
            'ruleset' => 'dki',
            'name' => 'DKI набор',
        ]);
        $duelSetId = self::add($smartTableGateway, CardSetTable::class, [
            'owner_id' => $ownerId,
            'ruleset' => 'duel',
            'name' => 'Duel набор',
        ]);

        $dkiHeroId = self::addDefinition(
            $smartTableGateway,
            $dkiSetId,
            'typed',
            ['hero'],
            'Некромант',
            ['hp' => 18, 'abilities' => '<p>Сила</p>'],
            null,
        );
        $dkiWallId = self::addDefinition(
            $smartTableGateway,
            $dkiSetId,
            'typed',
            ['enchantment', 'wall'],
            'Стена костей',
            ['mana_cost' => '3', 'wall' => 2, 'tags' => ['некроконструкт']],
            null,
        );
        $duelFighterId = self::addDefinition(
            $smartTableGateway,
            $duelSetId,
            'typed',
            ['fighter'],
            'Копейщик',
            ['might' => 3, 'rules' => '<p>Бой</p>'],
            null,
        );
        $duelImageId = self::addDefinition(
            $smartTableGateway,
            $duelSetId,
            'image',
            [],
            'Карта-картинка',
            [],
            $fileId,
        );

        $dkiDeckId = self::add($smartTableGateway, CardDeckTable::class, [
            'owner_id' => $ownerId,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'DKI колода',
        ]);
        $duelDeckId = self::add($smartTableGateway, CardDeckTable::class, [
            'owner_id' => $ownerId,
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Duel колода',
        ]);
        self::add($smartTableGateway, CardDeckEntryTable::class, [
            'deck_id' => $dkiDeckId,
            'definition_id' => $dkiHeroId,
            'count' => 1,
        ]);
        self::add($smartTableGateway, CardDeckEntryTable::class, [
            'deck_id' => $dkiDeckId,
            'definition_id' => $dkiWallId,
            'count' => 2,
        ]);
        self::add($smartTableGateway, CardDeckEntryTable::class, [
            'deck_id' => $duelDeckId,
            'definition_id' => $duelFighterId,
            'count' => 1,
        ]);
        self::add($smartTableGateway, CardDeckEntryTable::class, [
            'deck_id' => $duelDeckId,
            'definition_id' => $duelImageId,
            'count' => 1,
        ]);

        $dkiTableId = self::add($smartTableGateway, CardTableTable::class, [
            'host_id' => $ownerId,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'DKI стол',
            'status' => 'preparing',
            'version' => 1,
            'round' => 0,
            'phase' => '',
        ]);
        $duelTableId = self::add($smartTableGateway, CardTableTable::class, [
            'host_id' => $ownerId,
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Duel стол',
            'status' => 'running',
            'version' => 2,
            'round' => 1,
            'phase' => 'main',
        ]);
        $dkiSeatId = self::add($smartTableGateway, CardTableSeatTable::class, [
            'table_id' => $dkiTableId,
            'user_id' => $ownerId,
            'position' => 1,
            'deck_id' => $dkiDeckId,
        ]);
        self::add($smartTableGateway, CardTableSeatTable::class, [
            'table_id' => $dkiTableId,
            'position' => 2,
        ]);
        $duelSeatId = self::add($smartTableGateway, CardTableSeatTable::class, [
            'table_id' => $duelTableId,
            'user_id' => $ownerId,
            'position' => 1,
            'deck_id' => $duelDeckId,
        ]);
        self::add($smartTableGateway, CardTableSeatTable::class, [
            'table_id' => $duelTableId,
            'position' => 2,
        ]);
        self::add($smartTableGateway, CardTableSetupTable::class, [
            'table_id' => $dkiTableId,
            'seat_id' => $dkiSeatId,
            'scope_key' => 'seat:' . $dkiSeatId,
            'zone_code' => 'hero',
            'definition_id' => $dkiHeroId,
            'position' => 0,
        ]);

        $dkiStackZoneId = self::add($smartTableGateway, CardZoneTable::class, [
            'table_id' => $dkiTableId,
            'scope_key' => 'table',
            'code' => 'stack',
            'position' => 0,
        ]);
        $dkiGraveyardZoneId = self::add($smartTableGateway, CardZoneTable::class, [
            'table_id' => $dkiTableId,
            'seat_id' => $dkiSeatId,
            'scope_key' => 'seat:' . $dkiSeatId,
            'code' => 'graveyard',
            'position' => 1,
        ]);
        $duelBoardZoneId = self::add($smartTableGateway, CardZoneTable::class, [
            'table_id' => $duelTableId,
            'scope_key' => 'table',
            'code' => 'board',
            'position' => 1,
        ]);

        $dkiCommonInstanceId = self::add($smartTableGateway, CardInstanceTable::class, [
            'zone_id' => $dkiStackZoneId,
            'definition_id' => $dkiHeroId,
            'face_up' => false,
            'rotated' => false,
            'is_token' => false,
            'position' => 0,
        ]);
        $dkiCardInstanceId = self::add($smartTableGateway, CardInstanceTable::class, [
            'zone_id' => $dkiGraveyardZoneId,
            'definition_id' => $dkiWallId,
            'owner_seat_id' => $dkiSeatId,
            'controller_seat_id' => $dkiSeatId,
            'face_up' => true,
            'rotated' => true,
            'is_token' => false,
            'position' => 0,
        ]);
        $dkiTokenInstanceId = self::add($smartTableGateway, CardInstanceTable::class, [
            'zone_id' => $dkiGraveyardZoneId,
            'definition_id' => $dkiWallId,
            'source_instance_id' => $dkiCardInstanceId,
            'owner_seat_id' => $dkiSeatId,
            'controller_seat_id' => $dkiSeatId,
            'face_up' => true,
            'rotated' => false,
            'is_token' => true,
            'position' => 1,
        ]);
        $duelInstanceId = self::add($smartTableGateway, CardInstanceTable::class, [
            'zone_id' => $duelBoardZoneId,
            'definition_id' => $duelFighterId,
            'face_up' => true,
            'rotated' => false,
            'is_token' => false,
            'position' => 0,
        ]);

        $dkiCounterId = self::add($smartTableGateway, CardCounterTable::class, [
            'table_id' => $dkiTableId,
            'target_type' => 'card',
            'target_id' => $dkiCardInstanceId,
            'type' => 'reaction',
            'count' => 1,
        ]);
        $duelCounterId = self::add($smartTableGateway, CardCounterTable::class, [
            'table_id' => $duelTableId,
            'target_type' => 'table',
            'target_id' => $duelTableId,
            'type' => 'shield',
            'count' => 2,
        ]);
        $dkiOverrideId = self::add($smartTableGateway, CardOverrideTable::class, [
            'instance_id' => $dkiCardInstanceId,
            'field' => 'attack',
            'value' => 4,
            'until' => 'turn',
        ]);
        $dkiLinkId = self::add($smartTableGateway, CardLinkTable::class, [
            'table_id' => $dkiTableId,
            'parent_instance_id' => $dkiCardInstanceId,
            'child_instance_id' => $dkiTokenInstanceId,
            'kind' => 'attach',
            'position' => 0,
        ]);
        $dkiGuideId = self::add($smartTableGateway, CardGuideSectionTable::class, [
            'ruleset' => 'dki',
            'position' => 1,
            'title' => 'Ход',
            'html' => '<p>Правила DKI</p>',
        ]);
        $duelGuideId = self::add($smartTableGateway, CardGuideSectionTable::class, [
            'ruleset' => 'duel',
            'position' => 1,
            'title' => 'Дуэль',
            'html' => '<p>Правила дуэли</p>',
        ]);
        $dkiDeliveryId = self::add($smartTableGateway, CardTableDeliveryTable::class, [
            'table_id' => $dkiTableId,
            'version' => 2,
            'keys' => [['type' => 'card', 'id' => $dkiCardInstanceId]],
        ]);

        return [
            'dkiSetId' => $dkiSetId,
            'duelSetId' => $duelSetId,
            'dkiHeroDefinitionId' => $dkiHeroId,
            'dkiWallDefinitionId' => $dkiWallId,
            'duelFighterDefinitionId' => $duelFighterId,
            'duelImageDefinitionId' => $duelImageId,
            'dkiDeckId' => $dkiDeckId,
            'duelDeckId' => $duelDeckId,
            'dkiTableId' => $dkiTableId,
            'duelTableId' => $duelTableId,
            'dkiSeatId' => $dkiSeatId,
            'duelSeatId' => $duelSeatId,
            'dkiCommonInstanceId' => $dkiCommonInstanceId,
            'dkiCardInstanceId' => $dkiCardInstanceId,
            'dkiTokenInstanceId' => $dkiTokenInstanceId,
            'duelInstanceId' => $duelInstanceId,
            'dkiCounterId' => $dkiCounterId,
            'duelCounterId' => $duelCounterId,
            'dkiOverrideId' => $dkiOverrideId,
            'dkiLinkId' => $dkiLinkId,
            'dkiGuideId' => $dkiGuideId,
            'duelGuideId' => $duelGuideId,
            'dkiDeliveryId' => $dkiDeliveryId,
        ];
    }

    /**
     * Добавляет строку в таблицу.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     * @param class-string<SmartTableDefinition> $tableClass Карта.
     * @param array<string, mixed> $row Поля строки.
     *
     * @return int Id.
     */
    private static function add(ISmartTableGateway $smartTableGateway, string $tableClass, array $row): int
    {
        return $smartTableGateway->open($tableClass)->records()->add($row);
    }

    /**
     * Добавляет определение карты.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     * @param int $setId Набор.
     * @param string $form Форма карты.
     * @param array<int, string> $types Типы.
     * @param string $name Имя.
     * @param array<string, mixed> $fields Поля.
     * @param int|null $imageId Файл.
     *
     * @return int Id.
     */
    private static function addDefinition(
        ISmartTableGateway $smartTableGateway,
        int $setId,
        string $form,
        array $types,
        string $name,
        array $fields,
        ?int $imageId,
    ): int {
        return self::add($smartTableGateway, CardDefinitionTable::class, [
            'set_id' => $setId,
            'form' => $form,
            'types' => $types,
            'name' => $name,
            'fields' => $fields,
            'image_id' => $imageId,
            'active' => true,
        ]);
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
