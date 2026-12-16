<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Interface\Service;

use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Публичный порт систем правил и их манифестов.
 */
interface IRuleSetManifests
{
    /**
     * Возвращает систему правил по коду (активную или выключенную).
     *
     * @param string $code Код системы.
     *
     * @return RuleSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый или не совпадает по коду.
     */
    public function getByCode(string $code): RuleSetRecord;

    /**
     * Возвращает список систем правил по id ASC.
     *
     * @param bool $includeInactive Включать ли выключенные.
     *
     * @return array<int, RuleSetRecord> Записи.
     *
     * @throws CardInvalidException Если выборка битая.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     */
    public function getList(bool $includeInactive = false): array;

    /**
     * Валидирует сырой манифест без записи в БД.
     *
     * @param array<string, mixed> $data Сырой манифест.
     *
     * @return RuleSetManifest Канонический DTO.
     *
     * @throws RuleSetManifestInvalidException Если схема нарушена.
     */
    public function validateManifest(array $data): RuleSetManifest;

    /**
     * Объединяет поля и блоки выбранных типов системы правил.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, mixed> $types Коды типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return TypeSchema Объединённая схема.
     *
     * @throws CardNotFoundException Если системы нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     * @throws CardInvalidException Если типы недопустимы или несовместимы.
     */
    public function resolveTypes(string $ruleset, array $types, array $allowedInactiveTypes = []): TypeSchema;

    /**
     * Объединяет поля и блоки типов по уже загруженному манифесту.
     *
     * @param RuleSetManifest $manifest Манифест системы правил.
     * @param array<int, mixed> $types Коды типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return TypeSchema Объединённая схема.
     *
     * @throws CardInvalidException Если типы недопустимы или несовместимы.
     */
    public function resolveTypesForManifest(
        RuleSetManifest $manifest,
        array $types,
        array $allowedInactiveTypes = [],
    ): TypeSchema;

    /**
     * Вставляет манифест, если строки с его кодом ещё нет.
     *
     * @param RuleSetManifest $manifest Уже провалидированный манифест.
     *
     * @return bool true, если строка вставлена; false — строка уже была.
     *
     * @throws CardInvalidException Если запись нарушила ограничения таблицы.
     */
    public function ensureManifest(RuleSetManifest $manifest): bool;
}
