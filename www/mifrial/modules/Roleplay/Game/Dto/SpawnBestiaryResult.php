<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Итог спавна пачки, сохраняемый в game_command.result.
 */
final class SpawnBestiaryResult
{
    /**
     * Создаёт итог.
     *
     * @param array<int, int> $npcIds Id созданных NPC.
     * @param int $creatureId Существо-источник.
     * @param int $batchId Id reservation пачки.
     * @param BestiaryMigrationView|null $migration Отчёт перевода на ревизию игры.
     *
     * @return void
     */
    public function __construct(
        public readonly array $npcIds,
        public readonly int $creatureId,
        public readonly int $batchId,
        public readonly ?BestiaryMigrationView $migration = null,
    ) {
    }

    /**
     * Разбирает нормализованный результат команды.
     *
     * @param array<string, mixed> $fields Поля.
     *
     * @return self Итог.
     *
     * @throws GameInvalidException Если результат битый.
     */
    public static function fromNormalized(array $fields): self
    {
        $npcIds = $fields['npcIds'] ?? null;
        if (!is_array($npcIds)) {
            throw new GameInvalidException('Spawn result has no npcIds');
        }

        foreach ($npcIds as $npcId) {
            if (!is_int($npcId)) {
                throw new GameInvalidException('Spawn result has an invalid npcId');
            }
        }

        $creatureId = $fields['creatureId'] ?? null;
        $batchId = $fields['batchId'] ?? null;
        if (!is_int($creatureId) || !is_int($batchId)) {
            throw new GameInvalidException('Spawn result has no creature or batch');
        }

        $migration = $fields['migration'] ?? null;
        $report = is_array($migration) ? BestiaryMigrationView::fromNormalized($migration) : null;

        return new self(array_values($npcIds), $creatureId, $batchId, $report);
    }

    /**
     * JSON-вид: именно он пишется в result и возвращается replay.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        $result = [
            'npcIds' => $this->npcIds,
            'creatureId' => $this->creatureId,
            'batchId' => $this->batchId,
        ];
        if ($this->migration !== null) {
            $result['migration'] = $this->migration->toArray();
        }

        return $result;
    }
}
