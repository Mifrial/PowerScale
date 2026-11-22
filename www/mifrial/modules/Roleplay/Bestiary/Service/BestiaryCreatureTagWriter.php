<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureTagRepository;

/**
 * Нормализация и транзакционная запись существа вместе с тегами.
 */
final class BestiaryCreatureTagWriter
{
    /**
     * Собирает writer.
     *
     * @param BestiaryCreatureTagRepository $tagRepository Хранение тегов.
     * @param BestiaryCreatureTagNormalizer $normalizer Нормализация.
     * @param ISmartTableGateway $smartTableGateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryCreatureTagRepository $tagRepository,
        private readonly BestiaryCreatureTagNormalizer $normalizer,
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
    }

    /**
     * Нормализует сырой ввод до входа в транзакцию.
     *
     * @param array<mixed> $rawTags Сырой список.
     *
     * @return array<int, array{code: string, label: string}> Теги.
     */
    public function normalize(array $rawTags): array
    {
        return $this->normalizer->normalize($rawTags);
    }

    /**
     * Пишет строку и теги в одной транзакции.
     *
     * @param callable(): BestiaryCreatureRecord $writeRow Запись строки существа.
     * @param array<mixed>|null $rawTags Сырые теги или null, если теги не меняются.
     *
     * @return BestiaryCreatureRecord Строка после записи.
     */
    public function writeWithTags(callable $writeRow, ?array $rawTags): BestiaryCreatureRecord
    {
        return $this->smartTableGateway->transaction(
            function () use ($writeRow, $rawTags): BestiaryCreatureRecord {
                $record = $writeRow();
                if ($rawTags !== null) {
                    $this->tagRepository->replace($record->getId(), $this->normalizer->normalize($rawTags));
                }

                return $record;
            },
        );
    }
}
