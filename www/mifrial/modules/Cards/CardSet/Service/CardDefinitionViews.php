<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;

/**
 * Батчевая сборка публичных JSON-видов определений карт.
 */
final class CardDefinitionViews implements ICardDefinitionViews
{
    private const CHUNK_SIZE = 500;

    /**
     * Создаёт сервис.
     *
     * @param CardDefinitionRepository $definitionRepository Определения.
     * @param CardSetRepository $cardSetRepository Наборы.
     * @param IRuleSetManifests $ruleSetManifests Манифесты.
     * @param IFiles $files Проекция живых файлов.
     * @param ICardHtmlSanitizer $htmlSanitizer Публичный санитайзер HTML-полей.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDefinitionRepository $definitionRepository,
        private readonly CardSetRepository $cardSetRepository,
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly IFiles $files,
        private readonly ICardHtmlSanitizer $htmlSanitizer,
    ) {
    }

    /**
     * Возвращает JSON-виды определений по их id.
     *
     * @param array<int, int> $definitionIds Идентификаторы определений.
     * @param bool $includeInactive Включать выключенные определения и наборы.
     *
     * @return array<int, array<string, mixed>> JSON-виды по id.
     */
    public function findViews(array $definitionIds, bool $includeInactive = true): array
    {
        $ids = $this->collectUniqueIds($definitionIds);
        if ($ids === []) {
            return [];
        }

        $definitions = $this->loadDefinitions($ids);
        $sets = $this->loadSetsFor($definitions);
        $included = $this->filterIncluded($definitions, $sets, $includeInactive);

        return $this->assembleViews($included, $sets);
    }

    /**
     * Собирает уникальные положительные id в порядке появления.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, int> Уникальные id.
     */
    private function collectUniqueIds(array $ids): array
    {
        $unique = [];
        foreach ($ids as $id) {
            if ($id > 0) {
                $unique[$id] = $id;
            }
        }

        return array_values($unique);
    }

    /**
     * Загружает определения чанками.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardDefinitionRecord> Записи по id.
     */
    private function loadDefinitions(array $ids): array
    {
        $records = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            foreach ($this->definitionRepository->findByIds($chunk) as $id => $record) {
                $records[$id] = $record;
            }
        }

        return $records;
    }

    /**
     * Загружает наборы определений чанками.
     *
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     *
     * @return array<int, CardSetRecord> Наборы по id.
     */
    private function loadSetsFor(array $definitions): array
    {
        $setIds = [];
        foreach ($definitions as $definition) {
            $setIds[$definition->getSetId()] = $definition->getSetId();
        }

        $sets = [];
        foreach (array_chunk(array_values($setIds), self::CHUNK_SIZE) as $chunk) {
            foreach ($this->cardSetRepository->findByIds($chunk) as $id => $set) {
                $sets[$id] = $set;
            }
        }

        return $sets;
    }

    /**
     * Отбрасывает скрытые определения при includeInactive=false.
     *
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardSetRecord> $sets Наборы.
     * @param bool $includeInactive Включать выключенные.
     *
     * @return array<int, CardDefinitionRecord> Отобранные определения.
     */
    private function filterIncluded(array $definitions, array $sets, bool $includeInactive): array
    {
        if ($includeInactive) {
            return $definitions;
        }

        $included = [];
        foreach ($definitions as $id => $definition) {
            $set = $sets[$definition->getSetId()] ?? null;
            if ($definition->isActive() && $set !== null && $set->isActive()) {
                $included[$id] = $definition;
            }
        }

        return $included;
    }

    /**
     * Собирает JSON-виды по загруженным определениям и наборам.
     *
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardSetRecord> $sets Наборы.
     *
     * @return array<int, array<string, mixed>> JSON-виды.
     */
    private function assembleViews(array $definitions, array $sets): array
    {
        $manifests = [];
        $schemas = [];
        $prepared = [];
        $fileIds = [];
        foreach ($definitions as $id => $definition) {
            $prepared[$id] = $this->prepareRecord($definition, $sets, $manifests, $schemas, $fileIds);
        }

        $activeFiles = $this->loadActiveFiles($fileIds);
        $views = [];
        foreach ($prepared as $id => $item) {
            $views[$id] = CardDefinitionViewAssembler::assembleProjection(
                $item['record'],
                $item['ruleset'],
                $item['imageFieldCodes'],
                $activeFiles,
                $item['fields'],
            );
        }

        return $views;
    }

    /**
     * Готовит данные проекции одного определения.
     *
     * @param CardDefinitionRecord $definition Определение.
     * @param array<int, CardSetRecord> $sets Наборы.
     * @param array<string, RuleSetManifest> $manifests Кэш манифестов.
     * @param array<string, TypeSchema> $schemas Кэш схем.
     * @param array<int, int> $fileIds Набор id файлов.
     *
     * @return array{record: CardDefinitionRecord, ruleset: string, imageFieldCodes: array<int, string>,
     *     fields: array<string, mixed>} Данные.
     */
    private function prepareRecord(
        CardDefinitionRecord $definition,
        array $sets,
        array &$manifests,
        array &$schemas,
        array &$fileIds,
    ): array {
        $set = $sets[$definition->getSetId()] ?? null;
        if (!$set instanceof CardSetRecord) {
            throw new CardNotFoundException('Card set was not found');
        }

        $schema = $this->resolveSchema($definition, $set->getRuleset(), $manifests, $schemas);
        $manifest = $manifests[$set->getRuleset()] ?? null;
        $imageCodes = CardDefinitionViewAssembler::getImageFieldCodes($definition, $schema);
        $htmlCodes = CardDefinitionViewAssembler::getHtmlFieldCodes($definition, $schema, $manifest);
        foreach (CardDefinitionViewAssembler::collectFileIds($definition, $imageCodes) as $fileId) {
            $fileIds[$fileId] = $fileId;
        }

        return [
            'record' => $definition,
            'ruleset' => $set->getRuleset(),
            'imageFieldCodes' => $imageCodes,
            'fields' => CardDefinitionViewAssembler::sanitizeHtmlFields(
                $definition->getFields(),
                $htmlCodes,
                $this->htmlSanitizer,
            ),
        ];
    }

    /**
     * Возвращает схему типов с кэшем манифеста.
     *
     * @param CardDefinitionRecord $definition Определение.
     * @param string $ruleset Код системы.
     * @param array<string, RuleSetManifest> $manifests Кэш манифестов.
     * @param array<string, TypeSchema> $schemas Кэш схем.
     *
     * @return TypeSchema|null Схема или null для карты-картинки.
     */
    private function resolveSchema(
        CardDefinitionRecord $definition,
        string $ruleset,
        array &$manifests,
        array &$schemas,
    ): ?TypeSchema {
        if ($definition->getForm() !== CardForm::TYPED) {
            return null;
        }

        if (!isset($manifests[$ruleset])) {
            $manifests[$ruleset] = $this->ruleSetManifests->getByCode($ruleset)->getManifest();
        }

        $schemaKey = $ruleset . '|' . implode("\0", $definition->getTypes());
        if (!isset($schemas[$schemaKey])) {
            $schemas[$schemaKey] = $this->ruleSetManifests->resolveTypesForManifest(
                $manifests[$ruleset],
                $definition->getTypes(),
                $definition->getTypes(),
            );
        }

        return $schemas[$schemaKey];
    }

    /**
     * Загружает живые файлы чанками.
     *
     * @param array<int, int> $fileIds Уникальные id файлов.
     *
     * @return array<int, FileRecord> Живые файлы по id.
     */
    private function loadActiveFiles(array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }

        $activeFiles = [];
        foreach (array_chunk(array_values($fileIds), self::CHUNK_SIZE) as $chunk) {
            foreach ($this->files->activeFiles($chunk) as $id => $file) {
                $activeFiles[$id] = $file;
            }
        }

        return $activeFiles;
    }
}
