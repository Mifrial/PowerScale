<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Roleplay\Map\Dto\MapSymbolRecord;
use Mifrial\Roleplay\Map\Repository\MapSymbolRepository;

/**
 * Штампы карты: чтение и запись.
 */
final class MapSymbolStore
{
    /**
     * Создаёт стор.
     *
     * @param MapSymbolRepository $symbolRepository Строки штампов.
     *
     * @return void
     */
    public function __construct(
        private readonly MapSymbolRepository $symbolRepository,
    ) {
    }

    /**
     * Штампы карты.
     *
     * @param int $mapId Карта.
     *
     * @return array<int, MapSymbolRecord> Штампы.
     */
    public function findSymbols(int $mapId): array
    {
        return $this->symbolRepository->findByMap($mapId);
    }

    /**
     * Добавляет штамп.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return int Id.
     */
    public function addSymbol(array $fields): int
    {
        return $this->symbolRepository->add($fields);
    }

    /**
     * Пишет поля штампа.
     *
     * @param int $symbolId Штамп.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     */
    public function updateSymbol(int $symbolId, array $fields): void
    {
        $this->symbolRepository->update($symbolId, $fields);
    }

    /**
     * Удаляет штамп.
     *
     * @param int $symbolId Штамп.
     *
     * @return void
     */
    public function deleteSymbol(int $symbolId): void
    {
        $this->symbolRepository->delete($symbolId);
    }
}
