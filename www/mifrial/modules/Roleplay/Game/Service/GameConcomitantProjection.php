<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;

/**
 * Проекция живых сопутствующих действий боя для интерфейса.
 *
 * Внутренняя карта прогресса остаётся серверной: наружу уходят только код
 * карточки, прогресс, цель и выбранные коды. Лимит ходового ресурса считается
 * по уже собранным листам боя, без повторного чтения снапшотов.
 */
final class GameConcomitantProjection
{
    private readonly GameConcomitant $rules;

    private readonly GameResourceLimit $limits;

    /**
     * Создаёт чтение.
     *
     * @param GameStrikeSheets $sheets Снимки листов.
     * @param GameBattleRepository $battles Строки боя.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeSheets $sheets,
        private readonly GameBattleRepository $battles,
    ) {
        $this->rules = new GameConcomitant();
        $this->limits = new GameResourceLimit();
    }

    /**
     * Карта попутчиков по ключам акторов.
     *
     * @param GameRecord $game Игра.
     * @param int $battleId Бой.
     * @param array<string, array<string, mixed>> $sheetRows Листы боя по ключам `kind:id`.
     *
     * @return array<string, array{riders: list<array<string, mixed>>}> Проекция.
     *
     * @throws GameInvalidException Если прогресс или лист битые.
     */
    public function of(GameRecord $game, int $battleId, array $sheetRows): array
    {
        $battle = $this->battles->find($battleId);
        if ($battle === null) {
            return [];
        }

        $progress = $battle->getActionProgress();
        $result = [];
        foreach ($progress as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $riders = $this->rules->riders($progress, $key);
            if ($riders === []) {
                continue;
            }

            ksort($riders);
            $limit = $this->limitOfAny($game, $sheetRows[$key] ?? null, $riders);
            $rows = [];
            foreach ($riders as $rider) {
                $rows[] = $this->rules->summary($rider, $limit);
            }

            $result[$key] = ['riders' => $rows];
        }

        return $result;
    }

    /**
     * Живой лимит ходового ресурса попутчиков.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed>|null $sheetRow Строка листа боя или null.
     * @param array<string, array<string, mixed>> $riders Попутчики.
     *
     * @return int Лимит.
     *
     * @throws GameInvalidException Если лист битый.
     */
    private function limitOfAny(GameRecord $game, ?array $sheetRow, array $riders): int
    {
        if ($sheetRow === null) {
            return 0;
        }

        foreach ($riders as $rider) {
            $target = is_array($rider['target'] ?? null) ? $rider['target'] : [];
            if (($target['kind'] ?? null) !== 'turn') {
                continue;
            }

            $code = is_string($target['resource_code'] ?? null) ? $target['resource_code'] : '';
            $sheet = is_array($sheetRow['sheet'] ?? null) ? $sheetRow['sheet'] : [];

            return $this->limits->of($this->sheets->ownerSlice($game, $sheetRow), $sheet, $code);
        }

        return 0;
    }
}
