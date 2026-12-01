<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Setup;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Map\Table\MapLibraryTable;
use Mifrial\Roleplay\Map\Table\MapTable;

/**
 * Создаёт библиотеки владельцам уже существующих карт.
 */
final class BackfillMapLibrariesStep implements ISetupStep
{
    private const PAGE_SIZE = 1000;

    /**
     * Создаёт шаг.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз таблиц.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
    }

    /**
     * Возвращает id шага.
     *
     * @return string Ключ шага.
     */
    public function getId(): string
    {
        return 'Roleplay/Map:backfill-map-libraries';
    }

    /**
     * Создаёт недостающие библиотеки по текущей видимости карт.
     *
     * @return void
     *
     * @throws KernelException Если чтение или запись не удались.
     */
    public function run(): void
    {
        try {
            $owners = $this->owners();
            $existing = $this->existingOwners();
            $rows = [];
            foreach ($owners as $ownerId => $isPublic) {
                if (isset($existing[$ownerId])) {
                    continue;
                }

                $rows[] = [
                    'owner_id' => $ownerId,
                    'name' => 'Библиотека карт',
                    'description' => '',
                    'visibility' => $isPublic ? 'public' : 'private',
                    'slot' => 1,
                ];
            }

            if ($rows !== []) {
                $this->smartTableGateway->open(MapLibraryTable::class)->records()->addMany($rows);
            }
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new KernelException('SETUP_FAILED', 'Map library backfill failed', $exception);
        }
    }

    /**
     * Владельцы карт и наличие публичной карты.
     *
     * @return array<int, bool> Id владельца => есть public-карта.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function owners(): array
    {
        $owners = [];
        $offset = 0;
        do {
            $rows = $this->smartTableGateway->open(MapTable::class)->records()->getList(new ListQuery(
                null,
                ['id' => 'ASC'],
                self::PAGE_SIZE,
                $offset,
                false,
                ['owner_id', 'visibility', 'is_archived'],
            ))->rows();
            foreach ($rows as $row) {
                $ownerId = (int) ($row['owner_id'] ?? 0);
                if ($ownerId < 1) {
                    continue;
                }

                $isPublic = ($row['visibility'] ?? '') === 'public' && ($row['is_archived'] ?? false) !== true;
                $owners[$ownerId] = ($owners[$ownerId] ?? false) || $isPublic;
            }

            $offset += self::PAGE_SIZE;
        } while (count($rows) === self::PAGE_SIZE);

        return $owners;
    }

    /**
     * Владельцы, у которых библиотека уже есть.
     *
     * @return array<int, bool> Id владельца => true.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function existingOwners(): array
    {
        $existing = [];
        $offset = 0;
        do {
            $rows = $this->smartTableGateway->open(MapLibraryTable::class)->records()->getList(new ListQuery(
                null,
                ['id' => 'ASC'],
                self::PAGE_SIZE,
                $offset,
                false,
                ['owner_id'],
            ))->rows();
            foreach ($rows as $row) {
                $ownerId = (int) ($row['owner_id'] ?? 0);
                if ($ownerId > 0) {
                    $existing[$ownerId] = true;
                }
            }

            $offset += self::PAGE_SIZE;
        } while (count($rows) === self::PAGE_SIZE);

        return $existing;
    }
}
