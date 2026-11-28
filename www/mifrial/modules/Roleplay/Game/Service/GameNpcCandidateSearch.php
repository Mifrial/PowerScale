<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;

/**
 * Отбор id NPC по тегам (AND) и подстроке имени/тегов: общий фильтр списка и счётчиков папок.
 */
final class GameNpcCandidateSearch
{
    /**
     * Создаёт отбор.
     *
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameNpcTagRepository $tagRepository Теги.
     * @param GameNpcTagNormalizer $normalizer Нормализация.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcRepository $npcRepository,
        private readonly GameNpcTagRepository $tagRepository,
        private readonly GameNpcTagNormalizer $normalizer,
    ) {
    }

    /**
     * Сужает id NPC по тегам (AND) и подстроке (OR по имени и тегам).
     *
     * @param int $gameId Игра.
     * @param array<mixed> $rawTags Сырые теги.
     * @param string $query Подстрока.
     *
     * @return array<int, int>|null Список id или null, если фильтра нет.
     */
    public function findIds(int $gameId, array $rawTags, string $query): ?array
    {
        $codes = array_column($this->normalizer->normalize($rawTags), 'code');
        $ids = null;
        if ($codes !== []) {
            $perCode = array_map(
                fn (string $code): array => $this->tagRepository->npcIdsByCode($gameId, $code),
                $codes,
            );
            $ids = array_values(array_intersect(...$perCode));
        }

        $needle = trim($query);
        if ($needle === '') {
            return $ids;
        }

        $nameIds = $this->npcRepository->npcIdsByName($gameId, $this->normalizer->labelLikePattern($needle));
        $tagIds = $this->tagRepository->npcIdsByText(
            $gameId,
            $this->normalizer->likePattern($needle),
            $this->normalizer->labelLikePattern($needle),
        );
        $queryIds = array_values(array_unique(array_merge($nameIds, $tagIds)));

        return $ids === null ? $queryIds : array_values(array_intersect($ids, $queryIds));
    }
}
