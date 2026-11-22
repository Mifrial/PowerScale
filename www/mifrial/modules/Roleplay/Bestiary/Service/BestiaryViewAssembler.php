<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureTagRepository;

/**
 * JSON-вид существа: лист остаётся внутри version, теги — рядом.
 */
final class BestiaryViewAssembler
{
    /**
     * Собирает вид.
     *
     * @param BestiaryCreatureTagRepository|null $tagRepository Хранение тегов или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ?BestiaryCreatureTagRepository $tagRepository = null,
    ) {
    }

    /**
     * Собирает вид одной строки.
     *
     * @param BestiaryCreatureRecord $record Существо.
     *
     * @return array<string, mixed> Вид.
     */
    public function assemble(BestiaryCreatureRecord $record): array
    {
        return $this->assembleMany([$record])[0];
    }

    /**
     * Собирает вид страницы одним запросом тегов.
     *
     * @param array<int, BestiaryCreatureRecord> $records Существа.
     *
     * @return array<int, array<string, mixed>> Виды.
     */
    public function assembleMany(array $records): array
    {
        $ids = array_map(static fn (BestiaryCreatureRecord $record): int => $record->getId(), $records);
        $tags = $this->tagRepository === null
            ? array_fill_keys($ids, [])
            : $this->tagRepository->forCreatureIds($ids);

        $views = [];
        foreach ($records as $record) {
            $views[] = [
                'id' => $record->getId(),
                'name' => $record->getName(),
                'scope' => $record->getScope(),
                'ownerId' => $record->getOwnerId(),
                'gameId' => $record->getGameId(),
                'baseRaceCode' => $record->getBaseRaceCode(),
                'sourceCreatureId' => $record->getSourceCreatureId(),
                'version' => $record->getVersion(),
                'actualVersion' => $record->getActualVersion(),
                'tags' => $tags[$record->getId()] ?? [],
            ];
        }

        return $views;
    }
}
