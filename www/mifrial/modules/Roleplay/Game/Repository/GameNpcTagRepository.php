<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\MinField;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Table\GameNpcTagTable;

/**
 * Хранение и выборка тегов NPC.
 */
final class GameNpcTagRepository
{
    private readonly IOpenedRecords $tagRecords;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
        $this->tagRecords = $smartTableGateway->open(GameNpcTagTable::class)->records();
    }

    /**
     * Полностью заменяет набор тегов NPC.
     *
     * @param int $npcId NPC.
     * @param int $gameId Игра.
     * @param array<int, array{code: string, label: string}> $tags Новые теги.
     *
     * @return void
     */
    public function replace(int $npcId, int $gameId, array $tags): void
    {
        foreach ($this->idsOfNpc($npcId) as $tagId) {
            $this->tagRecords->delete($tagId);
        }

        if ($tags === []) {
            return;
        }

        $rows = [];
        foreach ($tags as $tag) {
            $rows[] = [
                'npc_id' => $npcId,
                'game_id' => $gameId,
                'code' => $tag['code'],
                'label' => $tag['label'],
            ];
        }

        $this->tagRecords->addMany($rows);
    }

    /**
     * id NPC с точным тегом игры.
     *
     * @param int $gameId Игра.
     * @param string $code Код тега.
     *
     * @return array<int, int> Список id NPC.
     */
    public function npcIdsByCode(int $gameId, string $code): array
    {
        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
                new FilterCondition('code', '=', $code),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['npc_id'],
        ));

        return $this->collectNpcIds($result->rows());
    }

    /**
     * id NPC, у которых code или label содержат подстроку.
     *
     * @param int $gameId Игра.
     * @param string $codePattern Экранированный шаблон lower-case подстроки.
     * @param string $labelPattern Экранированный шаблон подстроки.
     *
     * @return array<int, int> Список id NPC.
     */
    public function npcIdsByText(int $gameId, string $codePattern, string $labelPattern): array
    {
        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
                new FilterGroup('OR', [
                    new FilterCondition('code', '%', $codePattern),
                    new FilterCondition('label', '%', $labelPattern),
                ]),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['npc_id'],
        ));

        return $this->collectNpcIds($result->rows());
    }

    /**
     * Метки подсказок игры: по одной на code.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, array{code: string, label: string}> Теги, отсортированные по code.
     */
    public function tagsOfGame(int $gameId): array
    {
        $result = $this->tagRecords->aggregate(new AggregateQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
            ]),
            ['code'],
            ['code', new MinField('label', 'min_label')],
            500,
        ));

        $tags = [];
        foreach ($result->rows() as $row) {
            $code = $row['code'] ?? null;
            $label = $row['min_label'] ?? null;
            if (!is_string($code) || !is_string($label)) {
                continue;
            }

            $tags[] = ['code' => $code, 'label' => $label];
        }

        usort($tags, static fn (array $left, array $right): int => $left['code'] <=> $right['code']);

        return $tags;
    }

    /**
     * Метки тегов для набора NPC одним запросом.
     *
     * @param array<int, int> $npcIds Список id NPC.
     *
     * @return array<int, list<array{code: string, label: string}>> id NPC => теги.
     */
    public function forNpcIds(array $npcIds): array
    {
        $byNpc = array_fill_keys($npcIds, []);
        if ($npcIds === []) {
            return $byNpc;
        }

        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('npc_id', '=', array_values($npcIds)),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['npc_id', 'code', 'label'],
        ));
        foreach ($result->rows() as $row) {
            $npcId = $row['npc_id'] ?? null;
            $code = $row['code'] ?? null;
            $label = $row['label'] ?? null;
            if (!is_int($npcId) || !is_string($code) || !is_string($label) || !array_key_exists($npcId, $byNpc)) {
                continue;
            }

            $byNpc[$npcId][] = ['code' => $code, 'label' => $label];
        }

        return $byNpc;
    }

    /**
     * id строк тегов одного NPC.
     *
     * @param int $npcId NPC.
     *
     * @return array<int, int> Список id.
     */
    private function idsOfNpc(int $npcId): array
    {
        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('npc_id', '=', $npcId),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['id'],
        ));

        $ids = [];
        foreach ($result->rows() as $row) {
            if (is_int($row['id'] ?? null)) {
                $ids[] = $row['id'];
            }
        }

        return $ids;
    }

    /**
     * Собирает уникальные id NPC из строк.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Список id NPC.
     */
    private function collectNpcIds(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (is_int($row['npc_id'] ?? null)) {
                $ids[$row['npc_id']] = $row['npc_id'];
            }
        }

        return array_values($ids);
    }
}
