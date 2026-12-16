<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Единая HTTP-пост-обработка стола: журнал после коммита, reconcile и сборка JSON.
 */
final class CardTableHttpResponder
{
    /**
     * Создаёт пост-обработчик.
     *
     * @param ICardTables $tables Столы.
     * @param CardTableViewAssembler $assembler JSON-проекции.
     * @param CardTableJournal $journal Журнал.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardTables $tables,
        private readonly CardTableViewAssembler $assembler,
        private readonly CardTableJournal $journal,
    ) {
    }

    /**
     * Чтение стола с догоном чата для host/seat.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(RequestActor $actor, int $tableId): array
    {
        $snapshot = $this->tables->getSnapshot($actor, $tableId);
        $access = $snapshot->getAccess();
        if ($access === 'host' || $access === 'seat') {
            $this->journal->reconcile($snapshot);
            $snapshot = $this->tables->getSnapshot($actor, $tableId);
        }

        return $this->assembler->assemble($snapshot, $actor);
    }

    /**
     * Свежий снимок и JSON.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(RequestActor $actor, int $tableId): array
    {
        return $this->assembler->assemble($this->tables->getSnapshot($actor, $tableId), $actor);
    }

    /**
     * Журнал команды и свежий JSON.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return array<string, mixed> JSON.
     */
    public function afterCommand(RequestActor $actor, CardTableCommandMeta $meta): array
    {
        $this->journal->record($meta);

        return $this->assemble($actor, $meta->getTableId());
    }

    /**
     * Журнал создания и свежий JSON.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> JSON.
     */
    public function afterCreate(RequestActor $actor, int $tableId): array
    {
        $this->journal->recordCreated($actor, $tableId);

        return $this->assemble($actor, $tableId);
    }

    /**
     * Журнал удаления.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return null Успех.
     */
    public function afterDelete(CardTableCommandMeta $meta): null
    {
        $this->journal->recordDeleted($meta);

        return null;
    }
}
