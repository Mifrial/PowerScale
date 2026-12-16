<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardOverrideNew;
use Mifrial\Cards\CardTable\Dto\CardOverridePatch;
use Mifrial\Cards\CardTable\Dto\CardOverrideRecord;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_override`.
 */
final class CardOverrideRepository
{
    private const CHUNK = 500;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Оверрайды экземпляров.
     *
     * @param array<int, int> $instanceIds Экземпляры.
     *
     * @return array<int, CardOverrideRecord> Оверрайды.
     */
    public function findByInstanceIds(array $instanceIds): array
    {
        $unique = array_values(array_unique(array_filter($instanceIds, static fn (int $id): bool => $id > 0)));
        $records = [];
        foreach (array_chunk($unique, self::CHUNK) as $chunk) {
            $rows = $this->readList(ListQuery::fromOptions([
                'filter' => ['=instance_id' => $chunk],
                'sort' => ['field' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
            ]))->rows();
            foreach ($rows as $row) {
                $records[] = CardOverrideRecord::fromNormalized($row);
            }
        }

        return $records;
    }

    /**
     * Оверрайд экземпляра по полю.
     *
     * @param int $instanceId Экземпляр.
     * @param string $field Код поля.
     *
     * @return CardOverrideRecord|null Оверрайд.
     */
    public function getByInstanceAndField(int $instanceId, string $field): ?CardOverrideRecord
    {
        foreach ($this->findByInstanceIds([$instanceId]) as $record) {
            if ($record->getField() === $field) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Добавляет оверрайд.
     *
     * @param CardOverrideNew $new Поля.
     *
     * @return int Id.
     */
    public function add(CardOverrideNew $new): int
    {
        try {
            return $this->recordStore->add($new->fields());
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card override field is invalid', $exception);
        }
    }

    /**
     * Обновляет оверрайд.
     *
     * @param int $id Id.
     * @param CardOverridePatch $patch Поля.
     *
     * @return void
     */
    public function update(int $id, CardOverridePatch $patch): void
    {
        try {
            $this->recordStore->update($id, $patch->fields());
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card override was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card override update is invalid', $exception);
        }
    }

    /**
     * Удаляет оверрайд по id.
     *
     * @param int $id Id.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException) {
            return;
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card override delete is invalid', $exception);
        }
    }

    /**
     * Удаляет оверрайд экземпляра по полю.
     *
     * @param int $instanceId Экземпляр.
     * @param string $field Код поля.
     *
     * @return void
     */
    public function deleteByInstanceAndField(int $instanceId, string $field): void
    {
        $record = $this->getByInstanceAndField($instanceId, $field);
        if ($record instanceof CardOverrideRecord) {
            $this->delete($record->getId());
        }
    }

    /**
     * Удаляет оверрайды экземпляров.
     *
     * @param array<int, int> $instanceIds Экземпляры.
     *
     * @return void
     */
    public function deleteByInstanceIds(array $instanceIds): void
    {
        foreach ($this->findByInstanceIds($instanceIds) as $record) {
            $this->delete($record->getId());
        }
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $query Запрос.
     *
     * @return ListResult Результат.
     */
    private function readList(ListQuery $query): ListResult
    {
        try {
            return $this->recordStore->getList($query, null);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card override list is invalid', $exception);
        }
    }
}
