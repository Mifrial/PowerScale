<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Setup;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Schema\DdlFailedException;
use Mifrial\Core\SmartTable\Exception\Schema\SchemaMismatchException;
use Mifrial\Core\SmartTable\Exception\Schema\TableMissingException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Schema\GameSceneSchema;

/**
 * Добавляет в таблицы игровой сцены колонки, появившиеся после первой установки.
 */
final class AlignGameSceneColumnsStep implements ISetupStep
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
        return 'Roleplay/Game:align-game-scene-columns';
    }

    /**
     * Приводит таблицы сцены к картам заголовка.
     *
     * @return void
     *
     * @throws KernelException Если DDL отклонён.
     */
    public function run(): void
    {
        foreach (GameSceneSchema::getTableClasses() as $tableClass) {
            $schema = $this->smartTableGateway->open($tableClass)->schema();
            if (!$schema->exists()) {
                continue;
            }

            try {
                $schema->forceUpdateTable();
            } catch (
                TableMissingException
                | SchemaMismatchException
                | MapInvalidException
                | DdlFailedException $exception
            ) {
                throw new KernelException(
                    'SETUP_FAILED',
                    'Game scene columns align failed',
                    $exception,
                );
            }
        }
    }
}
