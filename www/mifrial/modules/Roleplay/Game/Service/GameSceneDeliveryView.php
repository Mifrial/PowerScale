<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

/**
 * Фильтр SSE-дескриптора сцены для одного получателя.
 *
 * Скрытые фигуры не должны выдавать чужому игроку даже id: дескриптор несёт
 * снимок видимости на момент команды, потому что снятой строки в `game_piece`
 * уже может не быть.
 */
final class GameSceneDeliveryView
{
    /**
     * Дескриптор без чужих скрытых фигур.
     *
     * @param bool $master Ведущий ли актор.
     * @param int $actorUserId Актор.
     * @param array<int, array<string, mixed>> $keys Ключи строки outbox.
     *
     * @return array<string, mixed>|null Дескриптор или null, если событие не для актора.
     */
    public function visible(bool $master, int $actorUserId, array $keys): ?array
    {
        $descriptor = $this->descriptorOf($keys);
        if ($descriptor === null) {
            return null;
        }

        $changed = $descriptor['changed'];
        $visibility = $descriptor['visibility'] ?? [];
        if (!is_array($visibility)) {
            $visibility = [];
        }

        $fogEnabled = ($descriptor['fogEnabled'] ?? false) === true;
        unset($descriptor['visibility'], $descriptor['fogEnabled']);
        $pieces = $this->pieceIds($changed['pieces'] ?? [], $visibility, $actorUserId, $master);
        $removed = $this->pieceIds($changed['removed'] ?? [], $visibility, $actorUserId, $master);
        if ($fogEnabled) {
            // При тумане и игрок, и ведущий с выключенным «Видеть всё»
            // перечитывают маску после любого изменения сцены.
            $changed['fog'] = true;
            if (!$master) {
                // При тумане игрок не узнаёт даже id изменившихся фигур: клиент
                // перечитает видимые фигуры и маску после сигнала `fog`.
                $pieces = [];
                $removed = [];
            }
        }

        $flags = $this->flags($changed);
        if ($pieces === [] && $removed === [] && !in_array(true, $flags, true)) {
            return null;
        }

        $descriptor['changed'] = ['pieces' => $pieces, 'removed' => $removed] + $flags;

        return $descriptor;
    }

    /**
     * Дескриптор с секцией changed из ключей outbox.
     *
     * @param array<int, array<string, mixed>> $keys Ключи строки outbox.
     *
     * @return array<string, mixed>|null Дескриптор или null.
     */
    private function descriptorOf(array $keys): ?array
    {
        $descriptor = $keys[0] ?? null;
        if (!is_array($descriptor) || !is_array($descriptor['changed'] ?? null)) {
            return null;
        }

        return $descriptor;
    }

    /**
     * Видимые актору id фигур.
     *
     * @param mixed $ids Список id из дескриптора.
     * @param array<int|string, mixed> $visibility Метаданные из outbox.
     * @param int $actorUserId Актор.
     * @param bool $master Ведущий ли актор.
     *
     * @return array<int, int> Id.
     */
    private function pieceIds(mixed $ids, array $visibility, int $actorUserId, bool $master): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $visible = [];
        foreach ($ids as $id) {
            if (!is_int($id)) {
                continue;
            }

            $meta = $visibility[$id] ?? null;
            if ($this->pieceVisible($meta, $actorUserId, $master)) {
                $visible[] = $id;
            }
        }

        return $visible;
    }

    /**
     * Видна ли фигура по сохранённым метаданным.
     *
     * @param mixed $meta Метаданные фигуры.
     * @param int $actorUserId Актор.
     * @param bool $master Ведущий ли актор.
     *
     * @return bool Флаг.
     */
    private function pieceVisible(mixed $meta, int $actorUserId, bool $master): bool
    {
        if (!is_array($meta)) {
            return $master;
        }

        return $master || ($meta['hidden'] ?? false) !== true || $this->pieceOwned($meta, $actorUserId);
    }

    /**
     * Владелец ли актор скрытой фигуры.
     *
     * @param array<string, mixed> $meta Метаданные фигуры.
     * @param int $actorUserId Актор.
     *
     * @return bool Флаг.
     */
    private function pieceOwned(array $meta, int $actorUserId): bool
    {
        if (($meta['actorKind'] ?? null) === 'character') {
            return ($meta['ownerUserId'] ?? null) === $actorUserId;
        }

        return ($meta['controlMode'] ?? null) === 'users'
            && is_array($meta['controlUserIds'] ?? null)
            && in_array($actorUserId, $meta['controlUserIds'], true);
    }

    /**
     * Флаги изменений сцены.
     *
     * @param array<string, mixed> $changed Секция changed.
     *
     * @return array<string, bool> Флаги.
     */
    private function flags(array $changed): array
    {
        return [
            'geometry' => ($changed['geometry'] ?? false) === true,
            'phase' => ($changed['phase'] ?? false) === true,
            'roster' => ($changed['roster'] ?? false) === true,
            'current' => ($changed['current'] ?? false) === true,
            'policy' => ($changed['policy'] ?? false) === true,
            'fog' => ($changed['fog'] ?? false) === true,
        ];
    }
}
