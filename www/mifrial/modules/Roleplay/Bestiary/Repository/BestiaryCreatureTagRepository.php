<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Описательные теги существа: запись и выборки по code.
 */
final class BestiaryCreatureTagRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $tagRecords Строки тегов.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $tagRecords,
    ) {
    }

    /**
     * Полностью заменяет набор тегов существа.
     *
     * @param int $creatureId Существо.
     * @param array<int, array{code: string, label: string}> $tags Новые теги.
     *
     * @return void
     */
    public function replace(int $creatureId, array $tags): void
    {
        $this->deleteExisting($creatureId);
        if ($tags === []) {
            return;
        }

        $newRows = [];
        foreach ($tags as $tag) {
            $newRows[] = [
                'creature_id' => $creatureId,
                'code' => $tag['code'],
                'label' => $tag['label'],
            ];
        }

        $this->tagRecords->addMany($newRows);
    }

    /**
     * Ид существ с точным тегом.
     *
     * @param string $code Код тега.
     *
     * @return array<int, int> Список id.
     */
    public function creatureIdsByCode(string $code): array
    {
        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('code', '=', $code)]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['creature_id'],
        ));

        $ids = [];
        foreach ($result->rows() as $row) {
            $creatureId = $row['creature_id'] ?? null;
            if (is_int($creatureId)) {
                $ids[$creatureId] = $creatureId;
            }
        }

        return array_values($ids);
    }

    /**
     * Теги набора существ одним запросом.
     *
     * @param array<int, int> $creatureIds Список id.
     *
     * @return array<int, list<array{code: string, label: string}>> id существа => теги.
     *
     * @throws BestiaryInvalidException Если строка тега бита.
     */
    public function forCreatureIds(array $creatureIds): array
    {
        $byCreature = array_fill_keys($creatureIds, []);
        if ($creatureIds === []) {
            return $byCreature;
        }

        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('creature_id', '=', array_values($creatureIds))]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['creature_id', 'code', 'label'],
        ));
        foreach ($result->rows() as $row) {
            $id = $row['creature_id'] ?? null;
            $code = $row['code'] ?? null;
            $label = $row['label'] ?? null;
            if (!is_int($id) || !is_string($code) || !is_string($label)) {
                throw new BestiaryInvalidException('Creature tag row is invalid');
            }

            if (array_key_exists($id, $byCreature)) {
                $byCreature[$id][] = ['code' => $code, 'label' => $label];
            }
        }

        return $byCreature;
    }

    /**
     * Удаляет текущие теги существа.
     *
     * @param int $creatureId Существо.
     *
     * @return void
     */
    private function deleteExisting(int $creatureId): void
    {
        $rows = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('creature_id', '=', $creatureId)]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['id'],
        ));
        foreach ($rows->rows() as $row) {
            $id = $row['id'] ?? null;
            if (is_int($id)) {
                $this->tagRecords->delete($id);
            }
        }
    }
}
