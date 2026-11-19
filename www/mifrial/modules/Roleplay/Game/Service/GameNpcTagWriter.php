<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Repository\GameNpcTagColorRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;

/**
 * Нормализация тегов и транзакционная запись строки NPC вместе с тегами.
 */
final class GameNpcTagWriter
{
    /**
     * Создаёт writer.
     *
     * @param GameNpcTagRepository $tagRepository Хранение тегов.
     * @param GameNpcTagColorRepository $colorRepository Словарь цветов.
     * @param GameNpcTagNormalizer $normalizer Нормализация.
     * @param ISmartTableGateway $smartTableGateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcTagRepository $tagRepository,
        private readonly GameNpcTagColorRepository $colorRepository,
        private readonly GameNpcTagNormalizer $normalizer,
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
    }

    /**
     * Нормализует сырой ввод до входа в транзакцию.
     *
     * @param array<mixed> $rawTags Сырой список.
     *
     * @return array<int, array{code: string, label: string}> Теги.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public function normalize(array $rawTags): array
    {
        return $this->normalizer->normalize($rawTags);
    }

    /**
     * Пишет строку и теги в одной транзакции.
     *
     * @param callable(): GameNpcRecord $writeRow Запись строки NPC.
     * @param int $gameId Игра.
     * @param array<int, array{code: string, label: string}> $tags Нормализованные теги.
     * @param bool $replace Менять ли теги.
     *
     * @return GameNpcRecord Строка после записи.
     */
    public function writeWithTags(
        callable $writeRow,
        int $gameId,
        array $tags,
        bool $replace,
    ): GameNpcRecord {
        return $this->smartTableGateway->transaction(
            function () use ($writeRow, $gameId, $tags, $replace): GameNpcRecord {
                $record = $writeRow();
                if ($replace) {
                    $this->tagRepository->replace($record->getId(), $gameId, $tags);
                    $this->colorRepository->ensureForCodes($gameId, array_column($tags, 'code'));
                }

                return $record;
            },
        );
    }
}
