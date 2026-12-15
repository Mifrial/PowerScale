<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Прямые счётчики NPC по папкам: только допустимые актору строки.
 */
final class GameNpcFolderCounts
{
    private const BATCH_SIZE = 500;

    /**
     * Создаёт счётчики.
     *
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameProjectionAccess $projectionAccess Видимость NPC.
     * @param GameNpcCandidateSearch $candidateSearch Отбор id по фильтру.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcRepository $npcRepository,
        private readonly GameProjectionAccess $projectionAccess,
        private readonly GameNpcCandidateSearch $candidateSearch,
    ) {
    }

    /**
     * Считает прямое число допустимых NPC в каждой папке игры.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param string $query Подстрока по имени и тегам.
     * @param array<mixed> $tags Точные теги (AND).
     * @param string $lifeStatus Фильтр all, alive или dead.
     *
     * @return array<string, int> Код папки => число NPC.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function countForGame(
        GameRecord $game,
        int $actorUserId,
        string $query = '',
        array $tags = [],
        string $lifeStatus = 'all',
    ): array {
        $lifeStatus = GameNpcLifeStatus::normalize($lifeStatus);
        $candidateIds = $this->candidateSearch->findIds($game->getId(), $tags, $query);
        if ($candidateIds === []) {
            return [];
        }

        $counts = [];
        $cursor = 0;
        while (true) {
            $rows = $this->npcRepository->getListAfter($game->getId(), $cursor, self::BATCH_SIZE, $candidateIds);
            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $cursor = $row->getId();
                $this->add($counts, $game, $row, $actorUserId, $lifeStatus);
            }
        }

        return $counts;
    }

    /**
     * Добавляет одну допустимую строку в счётчик её папки.
     *
     * @param array<string, int> $counts Счётчики.
     * @param GameRecord $game Игра.
     * @param GameNpcRecord $row Строка NPC.
     * @param int $actorUserId Актор.
     * @param string $lifeStatus Фильтр all, alive или dead.
     *
     * @return void
     */
    private function add(array &$counts, GameRecord $game, GameNpcRecord $row, int $actorUserId, string $lifeStatus): void
    {
        if (!$this->projectionAccess->npcAdmitted($game, $row, $actorUserId)) {
            return;
        }

        if (!GameNpcLifeStatus::matches($row->isDead(), $lifeStatus)) {
            return;
        }

        $code = $row->getFolderCode();
        $counts[$code] = ($counts[$code] ?? 0) + 1;
    }
}
