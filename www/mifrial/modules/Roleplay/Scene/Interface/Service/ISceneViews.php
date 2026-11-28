<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneBoardRecord;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneElementRecord;
use Mifrial\Roleplay\Scene\Interface\Record\ISceneEnclosureRecord;

/**
 * JSON-представление общих частей локации и игровой сцены.
 */
interface ISceneViews
{
    /**
     * Живые записи файлов подложек и ассетов.
     *
     * @param array<int, ISceneBoardRecord> $boards Поля.
     * @param array<int, ISceneElementRecord> $elements Элементы.
     *
     * @return array<int, FileRecord> Id файла → запись.
     */
    public function filesForRecords(array $boards, array $elements): array;

    /**
     * Поле в JSON.
     *
     * @param ISceneBoardRecord $boardRecord Поле.
     * @param FileRecord|null $baseFile Запись подложки.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleBoard(ISceneBoardRecord $boardRecord, ?FileRecord $baseFile): array;

    /**
     * Элемент в JSON.
     *
     * @param ISceneElementRecord $elementRecord Элемент.
     * @param FileRecord|null $assetFile Запись ассета.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleElement(ISceneElementRecord $elementRecord, ?FileRecord $assetFile): array;

    /**
     * Вложение в JSON.
     *
     * @param ISceneEnclosureRecord $enclosureRecord Вложение.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleEnclosure(ISceneEnclosureRecord $enclosureRecord): array;
}
