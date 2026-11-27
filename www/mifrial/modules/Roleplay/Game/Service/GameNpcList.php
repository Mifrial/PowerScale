<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcListInput;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagColorRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;

/**
 * Серверный список NPC: фильтр, видимость до пагинации, курсор и подсказки.
 */
final class GameNpcList
{
    /**
     * Создаёт сценарий.
     *
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameNpcTagRepository $tagRepository Теги.
     * @param GameNpcTagColorRepository $colorRepository Цвета тегов игры.
     * @param GameProjectionAccess $projectionAccess Доступ к игре и NPC.
     * @param IUserAccess $userAccess Актор.
     * @param GameNpcTagNormalizer $normalizer Нормализация.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcRepository $npcRepository,
        private readonly GameNpcTagRepository $tagRepository,
        private readonly GameNpcTagColorRepository $colorRepository,
        private readonly GameProjectionAccess $projectionAccess,
        private readonly IUserAccess $userAccess,
        private readonly GameNpcTagNormalizer $normalizer,
    ) {
    }

    /**
     * Возвращает страницу NPC.
     *
     * @param GetGameNpcListInput $input JSON.
     *
     * @return array<string, mixed> items, nextCursor и опциональные facets.
     *
     * @throws ActionException AUTH_REQUIRED, GAME_NOT_FOUND или INVALID_PARAMS.
     */
    public function list(GetGameNpcListInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $actorUserId = $actor->getUserId();
        $game = $this->projectionAccess->open(
            $input->gameId,
            $actorUserId,
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );
        $limit = $this->assertLimit($input->limit);
        $cursor = $this->parseCursor($input->cursor);
        $candidateIds = $this->candidateIds($game->getId(), $input->tags, $input->query);
        $folderCodes = $this->folderCodes($input->folderCodes);

        $page = $this->collectPage($game, $actorUserId, $candidateIds, $folderCodes, $cursor, $limit);
        $colors = $this->colorRepository->getColorsOfGame($game->getId());
        $result = [
            'items' => $this->itemsOf($page['items'], $colors),
            'nextCursor' => $page['nextCursor'],
        ];
        if ($input->withFacets) {
            $result['facets'] = ['tags' => $this->facetLabels($game->getId(), $colors)];
        }

        return $result;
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
    private function candidateIds(int $gameId, array $rawTags, string $query): ?array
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

    /**
     * Сканирует сырые строки до заполнения страницы.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param array<int, int>|null $candidateIds Допустимые id или null.
     * @param array<int, string> $folderCodes Коды папок или [] без фильтра.
     * @param int $cursor Начальный курсор.
     * @param int $limit Размер страницы.
     *
     * @return array{items: list<GameNpcRecord>, nextCursor: string|null} Страница.
     */
    private function collectPage(
        GameRecord $game,
        int $actorUserId,
        ?array $candidateIds,
        array $folderCodes,
        int $cursor,
        int $limit,
    ): array {
        if ($candidateIds === []) {
            return ['items' => [], 'nextCursor' => null];
        }

        $items = [];
        $scanned = $cursor;
        while (count($items) < $limit) {
            $batchSize = max($limit - count($items), 50);
            $rows = $this->readAfter($game->getId(), $scanned, $batchSize, $candidateIds, $folderCodes);
            if ($rows === []) {
                return ['items' => $items, 'nextCursor' => null];
            }

            [$items, $scanned] = $this->takeAdmitted($game, $actorUserId, $items, $rows, $scanned, $limit);
        }

        $nextCursor = $this->nextCursor($game->getId(), $scanned, $candidateIds, $folderCodes);

        return ['items' => $items, 'nextCursor' => $nextCursor];
    }

    /**
     * Читает шаг строк с учётом папок.
     *
     * @param int $gameId Игра.
     * @param int $cursor Курсор.
     * @param int $limit Размер шага.
     * @param array<int, int>|null $candidateIds Допустимые id или null.
     * @param array<int, string> $folderCodes Коды папок.
     *
     * @return array<int, GameNpcRecord> Строки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function readAfter(
        int $gameId,
        int $cursor,
        int $limit,
        ?array $candidateIds,
        array $folderCodes,
    ): array {
        return $this->npcRepository->getListAfter(
            $gameId,
            $cursor,
            $limit,
            $candidateIds,
            folderCodes: $folderCodes,
        );
    }

    /**
     * Следующий курсор или null, если строк больше нет.
     *
     * @param int $gameId Игра.
     * @param int $scanned Id последней просмотренной строки.
     * @param array<int, int>|null $candidateIds Допустимые id или null.
     * @param array<int, string> $folderCodes Коды папок.
     *
     * @return string|null Курсор.
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function nextCursor(
        int $gameId,
        int $scanned,
        ?array $candidateIds,
        array $folderCodes,
    ): ?string {
        $more = $this->readAfter($gameId, $scanned, 1, $candidateIds, $folderCodes);

        return $more === [] ? null : (string) $scanned;
    }

    /**
     * Добавляет допущенные строки в страницу, сдвигая курсор по всем сырым строкам.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param list<GameNpcRecord> $items Накопленные строки.
     * @param list<GameNpcRecord> $rows Сырые строки шага.
     * @param int $scanned id последней просмотренной строки.
     * @param int $limit Размер страницы.
     *
     * @return array{list<GameNpcRecord>, int} Страница и курсор.
     */
    private function takeAdmitted(
        GameRecord $game,
        int $actorUserId,
        array $items,
        array $rows,
        int $scanned,
        int $limit,
    ): array {
        foreach ($rows as $row) {
            $scanned = $row->getId();
            if ($this->projectionAccess->npcAdmitted($game, $row, $actorUserId)) {
                $items[] = $row;
            }

            if (count($items) >= $limit) {
                break;
            }
        }

        return [$items, $scanned];
    }

    /**
     * Собирает JSON-элементы страницы с цветными тегами одним запросом.
     *
     * @param list<GameNpcRecord> $records Строки.
     * @param array<string, string> $colors Цвета кодов игры.
     *
     * @return array<int, array<string, mixed>> Элементы.
     */
    private function itemsOf(array $records, array $colors): array
    {
        $tagsByNpc = $this->tagRepository->forNpcIds(array_map(
            static fn (GameNpcRecord $record): int => $record->getId(),
            $records,
        ));

        return array_map(
            static function (GameNpcRecord $record) use ($colors, $tagsByNpc): array {
                $version = $record->getVersion();
                $revision = $version['rulesRevision'] ?? null;
                $spaceCode = $version['spaceCode'] ?? null;

                return (new GameNpcListItem(
                    $record->getId(),
                    $record->getName(),
                    $record->getActualVersion(),
                    self::withColors($tagsByNpc[$record->getId()] ?? [], $colors),
                    is_int($revision) ? $revision : null,
                    is_string($spaceCode) ? $spaceCode : null,
                    $record->getBatchId(),
                    $record->getCreatureId(),
                    $record->getFolderCode(),
                    $record->getSortOrder(),
                ))->toJson();
            },
            $records,
        );
    }

    /**
     * Добавляет цвет к каждому тегу по его коду.
     *
     * @param array<int, array{code: string, label: string}> $tags Теги.
     * @param array<string, string> $colors Цвета кодов игры.
     *
     * @return array<int, array{code: string, label: string, color: string}> Теги с цветом.
     */
    private static function withColors(array $tags, array $colors): array
    {
        return array_map(
            static fn (array $tag): array => [
                'code' => $tag['code'],
                'label' => $tag['label'],
                'color' => $colors[$tag['code']] ?? GameNpcTagColorPalette::FALLBACK_COLOR,
            ],
            $tags,
        );
    }

    /**
     * Нормализует коды папок фильтра: '' — корень, остальные — нижний регистр.
     *
     * @param array<mixed> $rawCodes Сырые коды из входа.
     *
     * @return array<int, string> Уникальные коды.
     *
     * @throws ActionException INVALID_PARAMS, если тип или длина кода не подходят.
     */
    private function folderCodes(array $rawCodes): array
    {
        $codes = [];
        foreach ($rawCodes as $rawCode) {
            if (!is_string($rawCode)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folderCodes');
            }

            $code = $rawCode === ''
                ? ''
                : mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($rawCode)), 'UTF-8');
            if (mb_strlen($code) > 64) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folderCodes');
            }

            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Проверяет размер страницы.
     *
     * @param int $limit Размер.
     *
     * @return int Размер.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function assertLimit(int $limit): int
    {
        if ($limit < 1 || $limit > 200) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: limit');
        }

        return $limit;
    }

    /**
     * Приводит курсор к числу.
     *
     * @param string $cursor Курсор из JSON.
     *
     * @return int id последней просмотренной строки.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function parseCursor(string $cursor): int
    {
        if ($cursor === '') {
            return 0;
        }

        if (ctype_digit($cursor)) {
            return (int) $cursor;
        }

        throw new ActionException('INVALID_PARAMS', 'Invalid parameter: cursor');
    }

    /**
     * Теги-подсказки игры с цветами.
     *
     * @param int $gameId Игра.
     * @param array<string, string> $colors Цвета кодов игры.
     *
     * @return array<int, array{code: string, label: string, color: string}> Подсказки.
     */
    private function facetLabels(int $gameId, array $colors): array
    {
        return self::withColors($this->tagRepository->tagsOfGame($gameId), $colors);
    }
}
