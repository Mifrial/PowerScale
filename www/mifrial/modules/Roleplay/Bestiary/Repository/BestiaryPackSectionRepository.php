<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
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
use Mifrial\Roleplay\Bestiary\Dto\BestiarySectionRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiarySectionValues;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Дерево разделов пака. Замена дерева обнуляет section_code исчезнувших разделов.
 */
final class BestiaryPackSectionRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки разделов.
     * @param BestiaryPackCreatureRepository $creatures Вхождения пака.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
        private readonly BestiaryPackCreatureRepository $creatures,
    ) {
    }

    /**
     * Разделы пака.
     *
     * @param int $packId Пак.
     *
     * @return array<int, BestiarySectionRecord> Разделы.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getListByPack(int $packId): array
    {
        try {
            $rows = $this->records->getList(new ListQuery(
                new FilterGroup('AND', [new FilterCondition('pack_id', '=', $packId)]),
                ['sort_order' => 'ASC', 'id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                null,
            ))->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack section query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): BestiarySectionRecord => BestiarySectionRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Коды разделов пака.
     *
     * @param int $packId Пак.
     *
     * @return array<int, string> Коды.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function codesForPack(int $packId): array
    {
        return array_map(
            static fn (BestiarySectionRecord $section): string => $section->getCode(),
            $this->getListByPack($packId),
        );
    }

    /**
     * Атомарно заменяет дерево разделов; обнуляет ссылки на исчезнувшие коды.
     *
     * @param int $packId Пак.
     * @param array<int, BestiarySectionValues> $sections Новое дерево.
     * @param DateTime $now Время операции.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если поле/batch недопустимо.
     * @throws BestiaryNotFoundException Если старый раздел пропал.
     */
    public function replaceTree(int $packId, array $sections, DateTime $now): void
    {
        $oldCodes = $this->codesForPack($packId);
        $newCodes = array_map(static fn (BestiarySectionValues $s): string => $s->code, $sections);

        foreach ($this->getListByPack($packId) as $section) {
            try {
                $this->records->delete($section->getId());
            } catch (RowNotFoundException $exception) {
                throw new BestiaryNotFoundException('Pack section was not found', $exception);
            } catch (RowWriteFailedException $exception) {
                throw new BestiaryInvalidException('Pack section delete failed', $exception);
            }
        }

        if ($sections !== []) {
            $rows = array_map(static fn (BestiarySectionValues $s): array => $s->toRow($packId, $now), $sections);
            try {
                $this->records->addMany($rows);
            } catch (
                UniqueConstraintException
                | FieldRequiredException
                | FieldInvalidException
                | MapInvalidException
                | RowWriteFailedException $exception
            ) {
                throw new BestiaryInvalidException('Pack section row is invalid', $exception);
            }
        }

        $removed = array_values(array_diff($oldCodes, $newCodes));
        if ($removed !== []) {
            $this->creatures->clearSectionCodes($packId, $removed);
        }
    }
}
