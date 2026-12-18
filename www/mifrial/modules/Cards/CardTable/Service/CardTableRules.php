<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatResolution;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupZoneInput;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\User\Interface\Service\IUserAccounts;

/**
 * Правила членства, ролей, прав, переходов и валидации входа стола.
 */
final class CardTableRules
{
    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $manifests Манифесты.
     * @param IUserAccounts $userAccounts Учётные записи.
     * @param CardTableSeatResolver $seatResolver Резолвер стульев.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $manifests,
        private readonly IUserAccounts $userAccounts,
        private readonly CardTableSeatResolver $seatResolver = new CardTableSeatResolver(),
    ) {
    }

    /**
     * Нормализует название стола.
     *
     * @param string $raw Название.
     *
     * @return string Название после trim.
     */
    public function normalizeName(string $raw): string
    {
        $name = trim($raw);
        if ($name === '' || mb_strlen($name, 'UTF-8') > CardTableLimits::NAME_MAX) {
            throw new CardInvalidException('Card table name is invalid', null, ['field' => 'name']);
        }

        return $name;
    }

    /**
     * Проверяет активную систему и режим.
     *
     * @param string $rulesetCode Код системы.
     * @param string $modeCode Код режима.
     *
     * @return RuleSetRecord Запись системы.
     */
    public function resolveActiveRuleset(string $rulesetCode, string $modeCode): RuleSetRecord
    {
        $record = $this->manifests->getByCode(trim($rulesetCode));
        if (!$record->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive', null, ['field' => 'ruleset']);
        }

        $mode = $this->findMode($record->getManifest(), $modeCode);
        if ($mode === null || !$mode->isActive()) {
            throw new CardInvalidException('Card table mode is inactive or missing', null, ['field' => 'mode']);
        }

        return $record;
    }

    /**
     * Возвращает запись системы правил по коду (включая выключенную).
     *
     * @param string $rulesetCode Код системы.
     *
     * @return RuleSetRecord Запись.
     */
    public function getManifestRecord(string $rulesetCode): RuleSetRecord
    {
        return $this->manifests->getByCode($rulesetCode);
    }

    /**
     * Находит режим манифеста по коду.
     *
     * @param RuleSetManifest $manifest Манифест.
     * @param string $modeCode Код режима.
     *
     * @return ManifestMode|null Режим или null.
     */
    public function findMode(RuleSetManifest $manifest, string $modeCode): ?ManifestMode
    {
        foreach ($manifest->getModes() as $mode) {
            if ($mode->getCode() === $modeCode) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Возвращает режим стола или ошибку валидности.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $record Система правил.
     *
     * @return ManifestMode Режим.
     */
    public function requireMode(CardTableRecord $table, RuleSetRecord $record): ManifestMode
    {
        $mode = $this->findMode($record->getManifest(), $table->getMode());
        if ($mode === null || !$mode->isActive()) {
            throw new CardInvalidException('Card table mode is inactive or missing', null, ['field' => 'mode']);
        }

        return $mode;
    }

    /**
     * Находит объявление зоны по коду (включая выключенные).
     *
     * @param ManifestMode $mode Режим.
     * @param string $code Код зоны.
     *
     * @return ManifestZone|null Зона или null.
     */
    public function findZone(ManifestMode $mode, string $code): ?ManifestZone
    {
        foreach ($mode->getZones() as $zone) {
            if ($zone->getCode() === $code) {
                return $zone;
            }
        }

        return null;
    }

    /**
     * Разбирает строгий список стульев создания.
     *
     * @param mixed $raw Сырой список.
     * @param int $hostId Хост.
     * @param bool $hotSeat Хот-сит режим (резервы запрещены).
     *
     * @return array<int, array{reservedUserId: int|null}> Стулья.
     */
    public function parseSeats(mixed $raw, int $hostId, bool $hotSeat = false): array
    {
        $list = $this->requireList($raw, 'seats');
        if (count($list) < CardTableLimits::MIN_SEATS || count($list) > CardTableLimits::MAX_SEATS) {
            throw new CardInvalidException('Card table seats count is invalid', null, ['field' => 'seats']);
        }

        $seats = [];
        $reservedIds = [];
        foreach ($list as $index => $element) {
            $reserved = $this->parseSeatReservation($element, $index, $hostId, $reservedIds, $hotSeat);
            if ($hotSeat && $reserved !== null) {
                throw new CardInvalidException('Hot-seat table does not support reservations', null, [
                    'field' => 'seats.' . $index . '.reservedUserId',
                ]);
            }

            $seats[] = ['reservedUserId' => $reserved];
        }

        if (!$hotSeat) {
            $this->assertReservedUsersUsable($seats, $hostId, []);
        }

        return $seats;
    }

    /**
     * Разбирает строгий список ручных выборов зон.
     *
     * @param mixed $raw Сырой список.
     *
     * @return array<int, TableSetupZoneInput> Выборы.
     */
    public function parseZones(mixed $raw): array
    {
        $list = $this->requireList($raw, 'zones');
        $zones = [];
        $seen = [];
        foreach ($list as $index => $element) {
            $map = $this->objectMap($element, $index, 'zones');
            if (count($map) !== 2 || !array_key_exists('zoneCode', $map) || !array_key_exists('definitionIds', $map)) {
                throw $this->zonesError($index . '.zoneCode', 'Card zone choice has unknown keys');
            }

            $zoneCode = $map['zoneCode'];
            if (!is_string($zoneCode) || trim($zoneCode) === '') {
                throw $this->zonesError($index . '.zoneCode', 'Card zone code is invalid');
            }

            if (isset($seen[$zoneCode])) {
                throw $this->zonesError($index . '.zoneCode', 'Card zone code is duplicated');
            }

            $seen[$zoneCode] = true;
            $definitionIds = $this->parseDefinitionIds($map['definitionIds'], $index);
            $zones[] = new TableSetupZoneInput($zoneCode, $definitionIds);
        }

        return $zones;
    }

    /**
     * Роль пользователя в столе.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $userId Учётка.
     *
     * @return string host|seat|reserved|open|none.
     */
    public function getRelation(CardTableRecord $table, array $seats, int $userId): string
    {
        return $this->seatResolver->getRelation($table, $seats, $userId);
    }

    /**
     * Резолвит активный стул актора.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param RequestActor $actor Актор.
     * @param int|null $requestedSeatId Запрошенный стул.
     *
     * @return CardTableSeatResolution Результат.
     */
    public function resolveActiveSeat(
        CardTableRecord $table,
        array $seats,
        RequestActor $actor,
        ?int $requestedSeatId = null,
    ): CardTableSeatResolution {
        return $this->seatResolver->resolve($table, $seats, $actor, $requestedSeatId);
    }

    /**
     * Требует стул, контролируемый актором.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param RequestActor $actor Актор.
     * @param int $seatId Целевой стул.
     *
     * @return CardTableSeatRecord Стул.
     */
    public function assertControlledSeat(
        CardTableRecord $table,
        array $seats,
        RequestActor $actor,
        int $seatId,
    ): CardTableSeatRecord {
        return $this->seatResolver->assertControlledSeat($table, $seats, $actor, $seatId);
    }

    /**
     * Занят ли стул по доменным правилам стола.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул.
     *
     * @return bool Признак.
     */
    public function isSeatOccupied(CardTableRecord $table, CardTableSeatRecord $seat): bool
    {
        return $this->seatResolver->isSeatOccupied($table, $seat);
    }

    /**
     * Контролирует ли актор стул.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул.
     * @param int $actorId Учётка.
     *
     * @return bool Признак.
     */
    public function isSeatControlled(CardTableRecord $table, CardTableSeatRecord $seat, int $actorId): bool
    {
        return $this->seatResolver->isSeatControlled($table, $seat, $actorId);
    }

    /**
     * Стул, занятый пользователем.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $userId Учётка.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    public function getSeatByUser(array $seats, int $userId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getUserId() === $userId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Стул по id в списке.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $seatId Id.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    public function getSeatById(array $seats, int $seatId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getId() === $seatId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Есть ли свободный незарезервированный стул.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return bool Признак.
     */
    public function hasOpenSeat(CardTableRecord $table, array $seats): bool
    {
        return $this->seatResolver->hasOpenSeat($table, $seats);
    }

    /**
     * Требует статус стола.
     *
     * @param CardTableRecord $table Стол.
     * @param TableStatus $status Статус.
     *
     * @return void
     */
    public function assertStatus(CardTableRecord $table, TableStatus $status): void
    {
        if ($table->getStatus() !== $status) {
            throw new CardInvalidException('Card table status does not permit operation', null, ['field' => 'status']);
        }
    }

    /**
     * Проверяет ожидаемую версию до записей.
     *
     * @param CardTableRecord $table Текущая строка.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return void
     */
    public function assertVersion(CardTableRecord $table, int $expectedVersion): void
    {
        if ($table->getVersion() !== $expectedVersion) {
            throw new CardTableConflictException($expectedVersion, $table->getVersion());
        }
    }

    /**
     * Проверяет право на зону для занявшего стул.
     *
     * @param ManifestZone $zone Объявление зоны.
     * @param CardZoneRecord $zoneRecord Материализованная зона.
     * @param CardTableSeatRecord $seat Стул актора.
     *
     * @return bool Признак.
     */
    public function canUseZone(ManifestZone $zone, CardZoneRecord $zoneRecord, CardTableSeatRecord $seat): bool
    {
        if ($zone->getScope() === ZoneScope::TABLE || $zoneRecord->getSeatId() === null) {
            return !$zone->isOwnerOnly();
        }

        return $zoneRecord->getSeatId() === $seat->getId();
    }

    /**
     * Проверяет право на карту для занявшего стул.
     *
     * @param CardInstanceRecord $card Карта.
     * @param ManifestZone $zone Зона.
     * @param CardZoneRecord $zoneRecord Запись зоны.
     * @param CardTableSeatRecord $seat Стул актора.
     *
     * @return bool Признак.
     */
    public function canActOnCard(
        CardInstanceRecord $card,
        ManifestZone $zone,
        CardZoneRecord $zoneRecord,
        CardTableSeatRecord $seat,
    ): bool {
        if (!$this->canUseZone($zone, $zoneRecord, $seat)) {
            return false;
        }

        return $card->isFaceUp() || $card->getControllerSeatId() === $seat->getId();
    }

    /**
     * Личная ли зона по манифесту или записи.
     *
     * @param CardZoneRecord $zoneRecord Зона.
     *
     * @return bool Признак.
     */
    public function isSeatZone(CardZoneRecord $zoneRecord): bool
    {
        return $zoneRecord->getSeatId() !== null;
    }

    /**
     * Стул хоста (позиция 1).
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    public function getHostSeat(array $seats): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getPosition() === 1) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Проверяет существование/активность резервируемого пользователя.
     *
     * @param int $userId Пользователь.
     * @param int $hostId Хост.
     * @param array<int, CardTableSeatRecord> $seats Занятые/резервы.
     * @param int $excludeSeatId Стул, который меняется.
     *
     * @return bool Признак допустимости.
     */
    public function isReservationUserUsable(int $userId, int $hostId, array $seats, int $excludeSeatId = 0): bool
    {
        if ($userId === $hostId) {
            return false;
        }

        foreach ($seats as $seat) {
            if ($seat->getId() === $excludeSeatId) {
                continue;
            }

            if ($seat->getUserId() === $userId || $seat->getReservedUserId() === $userId) {
                return false;
            }
        }

        foreach ($this->userAccounts->getByIds([$userId]) as $user) {
            return $user->getId() === $userId && $user->isActive();
        }

        return false;
    }

    /**
     * Проверяет, что зона личная и её вид/источник соответствуют ожиданиям.
     *
     * @param ManifestZone $zone Зона.
     * @param StartingSource $source Ожидаемый источник.
     * @param ZoneScope $scope Ожидаемая область.
     * @param ZoneKind|null $kind Ожидаемый вид.
     *
     * @return bool Признак.
     */
    public function zoneMatches(
        ManifestZone $zone,
        StartingSource $source,
        ZoneScope $scope,
        ?ZoneKind $kind = null,
    ): bool {
        if (!$zone->isActive() || $zone->getScope() !== $scope) {
            return false;
        }

        if ($zone->getStarting()->getSource() !== $source) {
            return false;
        }

        return $kind === null || $zone->getKind() === $kind;
    }

    /**
     * Запрещает гостевые/недопустимые операции не участнику.
     *
     * @param string $relation Роль.
     * @param array<string> $allowed Допустимые роли.
     *
     * @return void
     */
    public function assertRelationAllowed(string $relation, array $allowed): void
    {
        if ($relation === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }

        if (!in_array($relation, $allowed, true)) {
            throw new CardTableDeniedException();
        }
    }

    /**
     * Разбирает резерв стула.
     *
     * @param mixed $element JSON.
     * @param int $index Индекс.
     * @param int $hostId Хост.
     * @param array<int, true> $reservedIds Уже встреченные резервы.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return int|null Резерв.
     */
    private function parseSeatReservation(
        mixed $element,
        int $index,
        int $hostId,
        array &$reservedIds,
        bool $hotSeat,
    ): ?int {
        $map = $this->objectMap($element, $index, 'seats');
        if (array_diff(array_keys($map), ['reservedUserId']) !== []) {
            throw new CardInvalidException('Card seat has unknown keys', null, ['field' => 'seats']);
        }

        $reserved = $map['reservedUserId'] ?? null;
        if ($reserved === null) {
            return null;
        }

        if (!is_int($reserved) || $reserved < 1) {
            throw new CardInvalidException('Reserved user is invalid', null, [
                'field' => 'seats.' . $index . '.reservedUserId',
            ]);
        }

        if ($hotSeat) {
            return $reserved;
        }

        if ($index === 0) {
            throw new CardInvalidException('Host seat cannot be reserved', null, ['field' => 'seats']);
        }

        if (isset($reservedIds[$reserved]) || $reserved === $hostId) {
            throw new CardInvalidException('Reserved user is duplicated or host', null, [
                'field' => 'seats.' . $index . '.reservedUserId',
            ]);
        }

        $reservedIds[$reserved] = true;

        return $reserved;
    }

    /**
     * Проверяет резервы создания через учётки.
     *
     * @param array<int, array{reservedUserId: int|null}> $seats Стулья.
     * @param int $hostId Хост.
     * @param array<int, CardTableSeatRecord> $existing Стулья (пусто).
     *
     * @return void
     */
    private function assertReservedUsersUsable(array $seats, int $hostId, array $existing): void
    {
        $ids = [];
        foreach ($seats as $seat) {
            if ($seat['reservedUserId'] !== null) {
                $ids[$seat['reservedUserId']] = $seat['reservedUserId'];
            }
        }

        $users = [];
        if ($ids !== []) {
            foreach ($this->userAccounts->getByIds(array_values($ids)) as $user) {
                $users[$user->getId()] = $user;
            }
        }

        foreach ($seats as $index => $seat) {
            $reserved = $seat['reservedUserId'];
            if ($reserved === null) {
                continue;
            }

            $usable = isset($users[$reserved]) && $users[$reserved]->isActive()
                && $this->isReservationUserUsable($reserved, $hostId, $existing);
            if (!$usable) {
                throw new CardInvalidException('Reserved user is invalid', null, [
                    'field' => 'seats.' . $index . '.reservedUserId',
                ]);
            }
        }
    }

    /**
     * Требует list из JSON.
     *
     * @param mixed $raw Значение.
     * @param string $field Поле.
     *
     * @return array<int, mixed> Список.
     */
    private function requireList(mixed $raw, string $field): array
    {
        if ($raw instanceof JsonObject || !is_array($raw) || !array_is_list($raw)) {
            throw new CardInvalidException('Card table list is invalid', null, ['field' => $field]);
        }

        return $raw;
    }

    /**
     * Приводит элемент к объекту.
     *
     * @param mixed $element Элемент.
     * @param int $index Индекс.
     *
     * @return array<string, mixed> Карта.
     */
    private function objectMap(mixed $element, int $index, string $prefix): array
    {
        if ($element instanceof JsonObject) {
            return $element->getMembers();
        }

        if (is_array($element) && $element !== [] && !array_is_list($element)) {
            return $element;
        }

        throw new CardInvalidException('Card table item must be an object', null, ['field' => $prefix . '.' . $index]);
    }

    /**
     * Разбирает список id определений.
     *
     * @param mixed $raw Значение.
     * @param int $index Индекс зоны.
     *
     * @return array<int, int> Id.
     */
    private function parseDefinitionIds(mixed $raw, int $index): array
    {
        if ($raw instanceof JsonObject || !is_array($raw) || !array_is_list($raw)) {
            throw $this->zonesError($index . '.definitionIds', 'Card zone definitionIds must be a list');
        }

        $ids = [];
        foreach ($raw as $definitionId) {
            if (!is_int($definitionId) || $definitionId < 1) {
                throw $this->zonesError($index . '.definitionIds', 'Card definitionId is invalid');
            }

            $ids[] = $definitionId;
        }

        return $ids;
    }

    /**
     * Ошибка зоны.
     *
     * @param string $suffix Суффикс поля.
     * @param string $message Сообщение.
     *
     * @return CardInvalidException Ошибка.
     */
    private function zonesError(string $suffix, string $message): CardInvalidException
    {
        return new CardInvalidException($message, null, ['field' => 'zones.' . $suffix]);
    }
}
