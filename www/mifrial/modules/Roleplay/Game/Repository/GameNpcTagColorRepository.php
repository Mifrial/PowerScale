<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Service\GameNpcTagColorPalette;
use Mifrial\Roleplay\Game\Service\GameNpcTagNormalizer;
use Mifrial\Roleplay\Game\Table\GameNpcTagColorTable;
use Mifrial\Roleplay\Game\Table\GameNpcTagTable;

/**
 * Словарь цветов тегов NPC: один оттенок на пару игра/код.
 */
final class GameNpcTagColorRepository
{
    private readonly IOpenedRecords $tagRecords;
    private readonly IOpenedRecords $colorRecords;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     * @param GameNpcTagColorPalette $palette Подбор свободного оттенка.
     * @param GameNpcTagNormalizer $normalizer Нормализация HEX.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
        private readonly GameNpcTagColorPalette $palette,
        private readonly GameNpcTagNormalizer $normalizer,
    ) {
        $this->tagRecords = $smartTableGateway->open(GameNpcTagTable::class)->records();
        $this->colorRecords = $smartTableGateway->open(GameNpcTagColorTable::class)->records();
    }

    /**
     * Возвращает цвета всех кодов игры: code → color.
     *
     * @param int $gameId Игра.
     *
     * @return array<string, string> Цвета по кодам.
     */
    public function getColorsOfGame(int $gameId): array
    {
        $stored = $this->getStoredColors($gameId);
        $usedColors = array_values($stored);
        $colors = [];
        foreach ($this->getCodesOfGame($gameId) as $code) {
            if (isset($stored[$code])) {
                $colors[$code] = $stored[$code];

                continue;
            }

            $color = $this->palette->pickFree($code, $usedColors);
            $colors[$code] = $color;
            $usedColors[] = $color;
        }

        return $colors;
    }

    /**
     * Создаёт записи словаря для кодов без цвета, не перезаписывая существующие.
     *
     * @param int $gameId Игра.
     * @param array<int, string> $codes Коды тегов.
     *
     * @return void
     */
    public function ensureForCodes(int $gameId, array $codes): void
    {
        if ($codes === []) {
            return;
        }

        $colors = $this->getColorsOfGame($gameId);
        $stored = $this->getStoredColors($gameId);
        $rows = [];
        foreach (array_unique($codes) as $code) {
            if (isset($stored[$code]) || !isset($colors[$code])) {
                continue;
            }

            $rows[] = ['game_id' => $gameId, 'code' => $code, 'color' => $colors[$code]];
        }

        if ($rows !== []) {
            $this->colorRecords->addMany($rows);
        }
    }

    /**
     * Нормализует payload и пакетно меняет цвета существующих кодов.
     *
     * @param int $gameId Игра.
     * @param array<mixed> $rawColors Сырой список `{code, color}`.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public function replaceFromPayload(int $gameId, array $rawColors): void
    {
        $this->replace($gameId, $this->normalizePayload($rawColors));
    }

    /**
     * Пакетно меняет цвета существующих кодов в одной транзакции.
     *
     * @param int $gameId Игра.
     * @param array<string, string> $colors Code → color уже нормализованный цвет.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS, если код не найден в игре.
     */
    public function replace(int $gameId, array $colors): void
    {
        foreach (array_keys($colors) as $code) {
            if (!$this->hasCodeOfGame($gameId, $code)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: colors');
            }
        }

        $this->smartTableGateway->transaction(function () use ($gameId, $colors): void {
            $existing = $this->getColorIds($gameId, array_keys($colors));
            foreach ($colors as $code => $color) {
                if (isset($existing[$code])) {
                    $this->colorRecords->update($existing[$code], ['color' => $color]);

                    continue;
                }

                $this->colorRecords->add(['game_id' => $gameId, 'code' => $code, 'color' => $color]);
            }
        });
    }

    /**
     * Приводит payload к карте code → color.
     *
     * @param array<mixed> $rawColors Сырой список `{code, color}`.
     *
     * @return array<string, string> Нормализованные цвета.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function normalizePayload(array $rawColors): array
    {
        $colors = [];
        foreach ($rawColors as $rawColor) {
            if (!is_array($rawColor)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: colors');
            }

            $code = $rawColor['code'] ?? null;
            if (!is_string($code) || $code === '' || isset($colors[$code])) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: colors');
            }

            $colors[$code] = $this->normalizer->normalizeColor($rawColor['color'] ?? null);
        }

        return $colors;
    }

    /**
     * Проверяет, что код тега существует в игре.
     *
     * @param int $gameId Игра.
     * @param string $code Код тега.
     *
     * @return bool true, если тег с таким кодом есть.
     */
    private function hasCodeOfGame(int $gameId, string $code): bool
    {
        return $this->tagRecords->getFirst(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
                new FilterCondition('code', '=', $code),
            ]),
            [],
            1,
            0,
            false,
            ['id'],
        )) !== null;
    }

    /**
     * Возвращает коды тегов игры в детерминированном порядке.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, string> Список кодов.
     */
    private function getCodesOfGame(int $gameId): array
    {
        $result = $this->tagRecords->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('game_id', '=', $gameId)]),
            ['code' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['code'],
        ));
        $codes = [];
        foreach ($result->rows() as $row) {
            $code = $row['code'] ?? null;
            if (is_string($code)) {
                $codes[$code] = $code;
            }
        }

        ksort($codes);

        return array_values($codes);
    }

    /**
     * Возвращает сохранённые цвета игры, включая записи без текущих тегов.
     *
     * @param int $gameId Игра.
     *
     * @return array<string, string> code → color.
     */
    private function getStoredColors(int $gameId): array
    {
        $result = $this->colorRecords->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('game_id', '=', $gameId)]),
            ['code' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['code', 'color'],
        ));
        $colors = [];
        foreach ($result->rows() as $row) {
            $code = $row['code'] ?? null;
            $color = $row['color'] ?? null;
            if (is_string($code) && is_string($color)) {
                $colors[$code] = $color;
            }
        }

        return $colors;
    }

    /**
     * Возвращает id записей словаря для набора кодов.
     *
     * @param int $gameId Игра.
     * @param array<int, string> $codes Коды.
     *
     * @return array<string, int> code → id записи.
     */
    private function getColorIds(int $gameId, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $result = $this->colorRecords->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('game_id', '=', $gameId),
                new FilterCondition('code', '=', array_values($codes)),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            ['id', 'code'],
        ));
        $ids = [];
        foreach ($result->rows() as $row) {
            $id = $row['id'] ?? null;
            $code = $row['code'] ?? null;
            if (is_int($id) && is_string($code)) {
                $ids[$code] = $id;
            }
        }

        return $ids;
    }
}
