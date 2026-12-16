<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Interface\Service;

/**
 * Публичный порт батчевых JSON-видов определений карт.
 */
interface ICardDefinitionViews
{
    /**
     * Возвращает JSON-виды определений по их id.
     *
     * @param array<int, int> $definitionIds Идентификаторы определений.
     * @param bool $includeInactive Включать выключенные определения и наборы.
     *
     * @return array<int, array<string, mixed>> JSON-виды по id; отсутствующих id нет.
     */
    public function findViews(array $definitionIds, bool $includeInactive = true): array;
}
