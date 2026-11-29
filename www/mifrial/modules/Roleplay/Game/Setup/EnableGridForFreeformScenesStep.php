<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Setup;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Table\GameSceneTable;

/**
 * Включает сетку в уже существующих freeform-сценах.
 *
 * Новые колонки получили default false, поэтому старые сцены остались без
 * сетки. Шаг одноразовый: пользовательские выключения после миграции не трогает.
 */
final class EnableGridForFreeformScenesStep implements ISetupStep
{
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
        return 'Roleplay/Game:enable-grid-for-freeform-scenes';
    }

    /**
     * Включает флаги сетки в freeform-сценах.
     *
     * @return void
     *
     * @throws KernelException Если запись не удалась.
     */
    public function run(): void
    {
        $opened = $this->smartTableGateway->open(GameSceneTable::class);
        if (!$opened->schema()->exists()) {
            return;
        }

        $page = $opened->records()->getList(new ListQuery(
            new FilterGroup('AND', [
                new FilterCondition('battleground_policy', '=', 'freeform'),
                new FilterCondition('show_grid', '=', false),
                new FilterCondition('snap_to_grid', '=', false),
            ]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
        foreach ($page->rows() as $row) {
            $id = $row['id'] ?? null;
            if (!is_int($id)) {
                continue;
            }

            try {
                $opened->records()->update($id, ['show_grid' => true, 'snap_to_grid' => true]);
            } catch (RowWriteFailedException $exception) {
                throw new KernelException('SETUP_FAILED', 'Freeform grid migration failed', $exception);
            }
        }
    }
}
