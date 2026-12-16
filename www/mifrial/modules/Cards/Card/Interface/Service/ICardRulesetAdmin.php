<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Interface\Service;

use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\CardRulesetConflictException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Админский порт записи систем правил.
 */
interface ICardRulesetAdmin
{
    /**
     * Список всех систем, включая выключенные.
     *
     * @return array<int, RuleSetRecord> Записи.
     *
     * @throws CardInvalidException Если выборка битая.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     */
    public function getList(): array;

    /**
     * Система правил по id.
     *
     * @param int $id Идентификатор.
     *
     * @return RuleSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     */
    public function get(int $id): RuleSetRecord;

    /**
     * Создаёт систему правил.
     *
     * @param array<string, mixed> $manifestData Сырой манифест.
     *
     * @return RuleSetRecord Созданная запись.
     *
     * @throws RuleSetManifestInvalidException Если манифест не проходит схему.
     * @throws CardInvalidException Если код занят или запись не удалась.
     */
    public function create(array $manifestData): RuleSetRecord;

    /**
     * Обновляет манифест без удаления сохранённых кодов.
     *
     * @param int $id Идентификатор.
     * @param array<string, mixed> $manifestData Сырой манифест.
     *
     * @return RuleSetRecord Обновлённая запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws RuleSetManifestInvalidException Если манифест не проходит схему или сменил код.
     * @throws CardRulesetConflictException Если удалён сохранённый код или пара.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function update(int $id, array $manifestData): RuleSetRecord;

    /**
     * Меняет флаг активности системы.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return RuleSetRecord Обновлённая запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     */
    public function setActive(int $id, bool $active): RuleSetRecord;
}
