<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Interface\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Чтение карт для других модулей без обычной проверки `map.get`.
 *
 * Доступ проверяет вызывающий модуль: игра открывает участникам карты из
 * своего набора, включая приватные карты владельца игры.
 */
interface IMapSharedViews
{
    /**
     * Краткие карты по id.
     *
     * @param array<int, int> $mapIds Id карт.
     *
     * @return array<int, array<string, mixed>> id карты → JSON; битые пропущены.
     */
    public function summaries(array $mapIds): array;

    /**
     * Полный снимок карты без проверки обычной видимости.
     *
     * @param int $mapId Карта.
     * @param array<int, int> $allowedMapIds Id карт, доступных актору для ссылок.
     *
     * @return array<string, mixed> JSON снимка.
     */
    public function load(int $mapId, array $allowedMapIds): array;

    /**
     * Может ли актор видеть карту по обычным правилам.
     *
     * @param RequestActor $actor Актор.
     * @param int $mapId Карта.
     *
     * @return bool Флаг.
     */
    public function canView(RequestActor $actor, int $mapId): bool;
}
