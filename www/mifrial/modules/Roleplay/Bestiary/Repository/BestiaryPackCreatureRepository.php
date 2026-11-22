<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Вхождения существ в вариации паков.
 */
final class BestiaryPackCreatureRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки вхождений.
     * @param BestiaryPackVariationRepository $variations Вариации.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
        private readonly BestiaryPackVariationRepository $variations,
    ) {
    }

    /**
     * Добавляет вхождение.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param string|null $sectionCode Раздел.
     * @param int $sortOrder Порядок.
     *
     * @return BestiaryPackCreatureRecord Строка.
     *
     * @throws BestiaryConflictException Если вхождение уже есть.
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если вставка не вернула строку.
     */
    public function add(
        int $variationId,
        int $creatureId,
        ?string $sectionCode,
        int $sortOrder,
    ): BestiaryPackCreatureRecord {
        try {
            $id = $this->records->add([
                'variation_id' => $variationId,
                'creature_id' => $creatureId,
                'section_code' => $sectionCode,
                'sort_order' => $sortOrder,
            ]);
        } catch (UniqueConstraintException $exception) {
            throw new BestiaryConflictException('Creature is already in variation', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack creature field is invalid', $exception);
        }

        $row = $this->records->getById($id);
        if ($row === null) {
            throw new BestiaryNotFoundException('Pack creature was not found');
        }

        return BestiaryPackCreatureRecord::fromNormalized($row);
    }

    /**
     * Убирает вхождение.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если строка не одна.
     */
    public function remove(int $variationId, int $creatureId): void
    {
        $record = $this->find($variationId, $creatureId);
        if ($record === null) {
            return;
        }

        try {
            $this->records->delete($record->getId());
        } catch (RowNotFoundException $exception) {
            return;
        } catch (RowWriteFailedException $exception) {
            throw new BestiaryInvalidException('Pack creature delete failed', $exception);
        }
    }

    /**
     * Ищет вхождение.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     *
     * @return BestiaryPackCreatureRecord|null Строка или null.
     *
     * @throws BestiaryInvalidException Если запрос битый.
     */
    public function find(int $variationId, int $creatureId): ?BestiaryPackCreatureRecord
    {
        try {
            $row = $this->records->getFirst(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('variation_id', '=', $variationId),
                    new FilterCondition('creature_id', '=', $creatureId),
                ]),
                ['id' => 'ASC'],
                1,
                0,
                false,
                null,
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack creature query is invalid', $exception);
        }

        return $row === null ? null : BestiaryPackCreatureRecord::fromNormalized($row);
    }

    /**
     * Переносит вхождение в другой раздел, сохраняя существо и вариацию.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param string|null $sectionCode Новый раздел.
     * @param int $sortOrder Порядок в разделе.
     *
     * @return BestiaryPackCreatureRecord Строка после записи.
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если вхождения нет.
     */
    public function setSection(
        int $variationId,
        int $creatureId,
        ?string $sectionCode,
        int $sortOrder,
    ): BestiaryPackCreatureRecord {
        $record = $this->find($variationId, $creatureId);
        if ($record === null) {
            throw new BestiaryNotFoundException('Pack creature was not found');
        }

        try {
            $this->records->update($record->getId(), [
                'section_code' => $sectionCode,
                'sort_order' => $sortOrder,
            ]);
        } catch (RowNotFoundException $exception) {
            throw new BestiaryNotFoundException('Pack creature was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack creature field is invalid', $exception);
        }

        $row = $this->records->getById($record->getId());
        if ($row === null) {
            throw new BestiaryNotFoundException('Pack creature was not found');
        }

        return BestiaryPackCreatureRecord::fromNormalized($row);
    }

    /**
     * Следующий порядок в разделе вариации.
     *
     * @param int $variationId Вариация.
     * @param string|null $sectionCode Раздел (null — корень).
     *
     * @return int Порядок на добавление.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function nextSortOrder(int $variationId, ?string $sectionCode): int
    {
        $max = -1;
        foreach ($this->getListByVariation($variationId) as $entry) {
            if ($entry->getSectionCode() === $sectionCode) {
                $max = max($max, $entry->getSortOrder());
            }
        }

        return $max + 1;
    }

    /**
     * Вхождения вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, BestiaryPackCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getListByVariation(int $variationId): array
    {
        return $this->collect(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('variation_id', '=', $variationId)]),
            ['sort_order' => 'ASC', 'id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
    }

    /**
     * Вхождения нескольких вариаций.
     *
     * @param array<int, int> $variationIds Вариации.
     *
     * @return array<int, BestiaryPackCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getListByVariations(array $variationIds): array
    {
        if ($variationIds === []) {
            return [];
        }

        return $this->collect(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('variation_id', '=', array_values($variationIds))]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
    }

    /**
     * Id существ вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, int> Id.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function creatureIdsForVariation(int $variationId): array
    {
        return array_map(
            static fn (BestiaryPackCreatureRecord $r): int => $r->getCreatureId(),
            $this->getListByVariation($variationId),
        );
    }

    /**
     * Входит ли существо в вариацию.
     *
     * @param int $creatureId Существо.
     * @param int $variationId Вариация.
     *
     * @return bool true, если входит.
     *
     * @throws BestiaryInvalidException Если запрос битый.
     */
    public function isCreatureInVariation(int $creatureId, int $variationId): bool
    {
        return $this->find($variationId, $creatureId) !== null;
    }

    /**
     * Обнуляет section_code для кодов, исчезнувших из дерева пака.
     *
     * @param int $packId Пак.
     * @param array<int, string> $removedCodes Удалённые коды.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function clearSectionCodes(int $packId, array $removedCodes): void
    {
        if ($removedCodes === []) {
            return;
        }

        $variationIds = array_map(
            static fn ($variation): int => $variation->getId(),
            $this->variations->getListByPack($packId),
        );
        if ($variationIds === []) {
            return;
        }

        foreach ($this->getListByVariations($variationIds) as $entry) {
            if (!in_array($entry->getSectionCode(), $removedCodes, true)) {
                continue;
            }

            try {
                $this->records->update($entry->getId(), ['section_code' => null]);
            } catch (RowNotFoundException) {
                continue;
            } catch (
                FieldRequiredException
                | FieldInvalidException
                | MapInvalidException
                | UniqueConstraintException
                | RowWriteFailedException $exception
            ) {
                throw new BestiaryInvalidException('Pack creature field is invalid', $exception);
            }
        }
    }

    /**
     * Проверяет, что код раздела относится к паку вхождения.
     *
     * @param int $packId Пак.
     * @param string|null $sectionCode Код раздела.
     * @param array<int, string> $knownCodes Известные коды пака.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если код неизвестен.
     */
    public function assertSectionCode(int $packId, ?string $sectionCode, array $knownCodes): void
    {
        if ($sectionCode !== null && !in_array($sectionCode, $knownCodes, true)) {
            throw new BestiaryInvalidException('Pack section code does not belong to pack ' . $packId);
        }
    }

    /**
     * Собирает строки запроса.
     *
     * @param ListQuery $query Запрос.
     *
     * @return array<int, BestiaryPackCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    private function collect(ListQuery $query): array
    {
        try {
            $rows = $this->records->getList($query)->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack creature query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): BestiaryPackCreatureRecord => BestiaryPackCreatureRecord::fromNormalized($row),
            $rows,
        );
    }
}
