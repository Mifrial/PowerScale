<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

/**
 * Временные состояния цели из наложенных эффектов.
 *
 * Строки добавляются в `states` отдельными записями с `runtime: true` и
 * `runtimeId`; хранимые строки не сливаются, не переписываются и не
 * снимаются. Агрегация, подавление и упадок — работа `StateEffectiveFields`,
 * то есть проекции, а не документа листа.
 */
final class CharacterRuntimeStates
{
    /**
     * Лист с добавленными временными строками.
     *
     * @param array<string, mixed> $sheet Документ листа.
     * @param array<int, array<string, mixed>> $runtimeStates Строки эффектов.
     *
     * @return array<string, mixed> Лист.
     */
    public function append(array $sheet, array $runtimeStates): array
    {
        $rows = $this->rows($sheet);
        $incoming = $this->incoming($rows, $runtimeStates);
        if ($incoming === []) {
            return $sheet;
        }

        $sheet['states'] = [...$rows, ...$incoming];

        return $sheet;
    }

    /**
     * Строки состояний листа.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return list<array<string, mixed>> Строки.
     */
    private function rows(array $sheet): array
    {
        $rows = $sheet['states'] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $kept = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * Временные строки, которых ещё нет в листе.
     *
     * Повторный пересчёт по уже дополненному листу не должен дублировать
     * строки: их узнают по `runtimeId`.
     *
     * @param array<int, array<string, mixed>> $rows Строки листа.
     * @param array<int, array<string, mixed>> $runtimeStates Временные строки.
     *
     * @return list<array<string, mixed>> Новые строки.
     */
    private function incoming(array $rows, array $runtimeStates): array
    {
        $known = [];
        foreach ($rows as $row) {
            $id = $row['runtimeId'] ?? null;
            if (is_string($id)) {
                $known[$id] = true;
            }
        }

        $incoming = [];
        foreach ($runtimeStates as $row) {
            $id = $row['runtimeId'] ?? null;
            if (is_string($id) && isset($known[$id])) {
                continue;
            }

            $incoming[] = $row;
            if (is_string($id)) {
                $known[$id] = true;
            }
        }

        return $incoming;
    }
}
