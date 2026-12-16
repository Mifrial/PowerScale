<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Собирает доменные метаданные команд для будущего журнала.
 */
final class CardTableCommandMetaFactory
{
    /**
     * Создаёт фабрику.
     *
     * @param ICardDefinitions $definitions Определения карт.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardDefinitions $definitions,
    ) {
    }

    /**
     * Метаданные созданного стола.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function forCreatedTable(RequestActor $actor, int $tableId): CardTableCommandMeta
    {
        return new CardTableCommandMeta(
            'cardTable.create',
            $tableId,
            $actor->getUserId(),
            1,
            'public',
            1,
            null,
            null,
        );
    }

    /**
     * Метаданные удалённого стола.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Подтверждённая версия.
     * @param int|null $chatId Чат удалённого стола.
     * @param string|null $name Имя удалённого стола.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function forDeletedTable(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $chatId = null,
        ?string $name = null,
    ): CardTableCommandMeta {
        return new CardTableCommandMeta(
            'cardTable.delete',
            $tableId,
            $actor->getUserId(),
            $expectedVersion,
            'public',
            1,
            null,
            null,
            ['chatId' => $chatId, 'name' => $name],
        );
    }

    /**
     * Метаданные выполненной команды по черновику callback.
     *
     * @param RequestActor $actor Актор.
     * @param string $action Код действия.
     * @param int $tableId Стол.
     * @param int $version Версия после коммита.
     * @param array<string, mixed> $draft Черновик visibility/affectedCount/card/details/relatedCard.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function forCommand(
        RequestActor $actor,
        string $action,
        int $tableId,
        int $version,
        array $draft,
    ): CardTableCommandMeta {
        $isPrivate = ($draft['visibility'] ?? 'public') === 'private';
        $affectedCount = is_int($draft['affectedCount'] ?? null) ? $draft['affectedCount'] : 0;
        [$cardId, $cardName] = $this->resolvePublicCard($draft['card'] ?? null, $isPrivate);
        [$relatedCardId, $relatedCardName] = $this->resolvePublicCard($draft['relatedCard'] ?? null, $isPrivate);
        $details = is_array($draft['details'] ?? null) ? $draft['details'] : [];

        return new CardTableCommandMeta(
            $action,
            $tableId,
            $actor->getUserId(),
            $version,
            $isPrivate ? 'private' : 'public',
            $affectedCount,
            $cardId,
            $cardName,
            $details,
            $relatedCardId,
            $relatedCardName,
        );
    }

    /**
     * Id и имя публичной карты черновика или два null.
     *
     * @param mixed $card Черновик карты.
     * @param bool $isPrivate Приватная команда.
     *
     * @return array{0: int|null, 1: string|null} Id и имя.
     */
    private function resolvePublicCard(mixed $card, bool $isPrivate): array
    {
        if ($isPrivate || !is_array($card) || ($card['publicFace'] ?? false) !== true) {
            return [null, null];
        }

        $cardId = is_int($card['id'] ?? null) ? $card['id'] : null;
        $definitionId = $card['definitionId'] ?? null;
        $cardName = $cardId !== null && is_int($definitionId) ? $this->findCardName($definitionId) : null;

        return [$cardId, $cardName];
    }

    /**
     * Имя определения карты на момент команды.
     *
     * @param int $definitionId Определение.
     *
     * @return string|null Имя.
     */
    private function findCardName(int $definitionId): ?string
    {
        $records = $this->definitions->findByIds([$definitionId], true);
        $record = $records[$definitionId] ?? null;
        if (!$record instanceof CardDefinitionRecord) {
            return null;
        }

        return $record->getName();
    }
}
