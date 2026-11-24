<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

/**
 * Чтение строк состояний листа для тиков конца хода.
 */
final class GameTurnSheetStates
{
    /**
     * Строки состояний листа.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return list<array<string, mixed>> Строки.
     */
    public function rows(array $sheet): array
    {
        $states = $sheet['states'] ?? [];
        if (!is_array($states)) {
            return [];
        }

        $rows = [];
        foreach ($states as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
