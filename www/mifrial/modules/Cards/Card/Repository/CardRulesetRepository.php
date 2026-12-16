<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Repository;

use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_ruleset`.
 */
final class CardRulesetRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $ruleSetRecords Строки `card_ruleset`.
     * @param RuleSetManifestValidator $validator Валидатор stored-манифестов.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $ruleSetRecords,
        private readonly RuleSetManifestValidator $validator,
    ) {
    }

    /**
     * Находит систему правил по коду.
     *
     * @param string $code Код системы.
     *
     * @return RuleSetRecord|null Запись или null.
     *
     * @throws CardInvalidException Если выборка или строка битая.
     * @throws RuleSetManifestInvalidException Если stored-манифест невалиден или code не совпадает.
     */
    public function findByCode(string $code): ?RuleSetRecord
    {
        try {
            $row = $this->ruleSetRecords->getUnique(ListQuery::fromOptions([
                'filter' => ['code' => $code],
                'limit' => 1,
            ]));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card ruleset query is invalid', $exception);
        }

        if ($row === null) {
            return null;
        }

        return $this->recordFromRow($row);
    }

    /**
     * Возвращает системы правил по id ASC.
     *
     * @param bool $includeInactive Включать ли выключенные.
     *
     * @return array<int, RuleSetRecord> Записи.
     *
     * @throws CardInvalidException Если выборка или строка битая.
     * @throws RuleSetManifestInvalidException Если stored-манифест невалиден или code не совпадает.
     */
    public function findAll(bool $includeInactive = false): array
    {
        try {
            $listResult = $this->ruleSetRecords->getList(ListQuery::fromOptions([
                'sort' => ['id' => 'asc'],
                'limit' => ListQuery::MAX_LIMIT,
            ]));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card ruleset list is invalid', $exception);
        }

        $records = [];
        foreach ($listResult->rows() as $row) {
            if (!$includeInactive && ($row['active'] ?? null) !== true) {
                continue;
            }

            $records[] = $this->recordFromRow($row);
        }

        return $records;
    }

    /**
     * Вставляет строку системы правил.
     *
     * @param RuleSetManifest $manifest Манифест.
     * @param bool $active Флаг активности.
     *
     * @return int Id строки.
     *
     * @throws CardInvalidException Если дубль code или поле неверно.
     */
    public function add(RuleSetManifest $manifest, bool $active = true): int
    {
        try {
            return $this->ruleSetRecords->add([
                'code' => $manifest->getCode(),
                'manifest' => $manifest->toArray(),
                'active' => $active,
            ]);
        } catch (UniqueConstraintException $exception) {
            throw new CardInvalidException('Card ruleset code is already used', $exception);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card ruleset field is invalid', $exception);
        }
    }

    /**
     * Возвращает систему правил по id.
     *
     * @param int $id Идентификатор строки.
     *
     * @return RuleSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если строка битая.
     * @throws RuleSetManifestInvalidException Если stored-манифест невалиден.
     */
    public function getById(int $id): RuleSetRecord
    {
        $row = $this->ruleSetRecords->getById($id);
        if ($row === null) {
            throw new CardNotFoundException('Card ruleset was not found');
        }

        return $this->recordFromRow($row);
    }

    /**
     * Перезаписывает манифест строки.
     *
     * @param int $id Идентификатор строки.
     * @param RuleSetManifest $manifest Манифест.
     * @param DateTime $now Момент изменения.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если поля недопустимы.
     */
    public function updateManifest(int $id, RuleSetManifest $manifest, DateTime $now): void
    {
        $this->write($id, ['manifest' => $manifest->toArray(), 'updated_at' => $now]);
    }

    /**
     * Меняет флаг активности системы правил.
     *
     * @param int $id Идентификатор строки.
     * @param bool $active Флаг.
     * @param DateTime $now Момент изменения.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function setActive(int $id, bool $active, DateTime $now): void
    {
        $this->write($id, ['active' => $active, 'updated_at' => $now]);
    }

    /**
     * Пишет поля строки с маппингом ошибок.
     *
     * @param int $id Идентификатор строки.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    private function write(int $id, array $values): void
    {
        try {
            $this->ruleSetRecords->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card ruleset was not found', $exception);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card ruleset field is invalid', $exception);
        }
    }

    /**
     * Собирает запись из строки и валидирует манифест.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return RuleSetRecord Запись.
     *
     * @throws CardInvalidException Если типы строки неверны.
     * @throws RuleSetManifestInvalidException Если манифест битый или не совпадает по коду.
     */
    private function recordFromRow(array $row): RuleSetRecord
    {
        $id = $row['id'] ?? null;
        $code = $row['code'] ?? null;
        $active = $row['active'] ?? null;
        $manifestData = $row['manifest'] ?? null;
        if (!is_int($id) || !is_string($code) || !is_bool($active)) {
            throw new CardInvalidException('Card ruleset row is invalid');
        }

        if (!is_array($manifestData)) {
            throw new RuleSetManifestInvalidException('Stored card ruleset manifest must be an object');
        }

        $manifest = $this->validator->validateManifest($manifestData);
        if ($manifest->getCode() !== $code) {
            throw new RuleSetManifestInvalidException('Stored manifest code does not match ruleset code');
        }

        return new RuleSetRecord($id, $code, $active, $manifest);
    }
}
