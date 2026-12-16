<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardFileSummary;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;

/**
 * Собирает JSON-вид определения карты со сводками картинок.
 */
final class CardDefinitionViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param IFiles $files Проекция файлов.
     * @param ICardSets $cardSets Наборы для кода системы.
     * @param IRuleSetManifests $ruleSetManifests Манифесты для image-полей.
     * @param ICardHtmlSanitizer $htmlSanitizer Публичный санитайзер HTML-полей.
     *
     * @return void
     */
    public function __construct(
        private readonly IFiles $files,
        private readonly ICardSets $cardSets,
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly ICardHtmlSanitizer $htmlSanitizer,
    ) {
    }

    /**
     * Собирает JSON определения.
     *
     * @param CardDefinitionRecord $record Запись.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(CardDefinitionRecord $record): array
    {
        $ruleset = $this->cardSets->getSet($record->getSetId(), true)->getRuleset();
        $schema = null;
        $manifest = null;
        if ($record->getForm() === CardForm::TYPED) {
            $manifest = $this->ruleSetManifests->getByCode($ruleset)->getManifest();
            $schema = $this->ruleSetManifests->resolveTypesForManifest(
                $manifest,
                $record->getTypes(),
                $record->getTypes(),
            );
        }

        $imageFieldCodes = self::getImageFieldCodes($record, $schema);
        $htmlFieldCodes = self::getHtmlFieldCodes($record, $schema, $manifest);
        $fields = self::sanitizeHtmlFields($record->getFields(), $htmlFieldCodes, $this->htmlSanitizer);
        $fileIds = self::collectFileIds($record, $imageFieldCodes);
        $activeFiles = $fileIds === [] ? [] : $this->files->activeFiles($fileIds);

        return self::assembleProjection($record, $ruleset, $imageFieldCodes, $activeFiles, $fields);
    }

    /**
     * Коды image-полей активной схемы.
     *
     * @param CardDefinitionRecord $record Запись.
     * @param TypeSchema|null $schema Схема типизированной карты или null.
     *
     * @return array<int, string> Коды полей.
     */
    public static function getImageFieldCodes(CardDefinitionRecord $record, ?TypeSchema $schema): array
    {
        if ($record->getForm() !== CardForm::TYPED || $schema === null) {
            return [];
        }

        $codes = [];
        foreach ($schema->getFields() as $field) {
            if ($field->getType() === CardFieldType::IMAGE) {
                $codes[] = $field->getCode();
            }
        }

        return $codes;
    }

    /**
     * Коды html-полей активной схемы, а также неактивных/сохранённых полей манифеста.
     *
     * @param CardDefinitionRecord $record Запись.
     * @param TypeSchema|null $schema Схема типизированной карты или null.
     * @param RuleSetManifest|null $manifest Манифест системы правил или null.
     *
     * @return array<int, string> Коды полей.
     */
    public static function getHtmlFieldCodes(
        CardDefinitionRecord $record,
        ?TypeSchema $schema,
        ?RuleSetManifest $manifest = null,
    ): array {
        if ($record->getForm() !== CardForm::TYPED || $schema === null) {
            return [];
        }

        $codes = [];
        foreach ($schema->getFields() as $field) {
            if ($field->getType() === CardFieldType::HTML) {
                $codes[$field->getCode()] = true;
            }
        }

        if ($manifest instanceof RuleSetManifest) {
            $declared = [];
            foreach ($manifest->getTypes() as $type) {
                foreach ($type->getFields() as $field) {
                    $fieldCode = $field->getCode();
                    $declared[$fieldCode] = true;
                    if ($field->getType() === CardFieldType::HTML) {
                        $codes[$fieldCode] = true;
                    }
                }
            }

            foreach (array_keys($record->getFields()) as $fieldCode) {
                if (!isset($declared[$fieldCode])) {
                    $codes[$fieldCode] = true;
                }
            }
        }

        return array_keys($codes);
    }

    /**
     * Санитизирует HTML-поля записи для публичной отдачи.
     *
     * @param array<string, mixed> $fields Поля записи.
     * @param array<int, string> $htmlFieldCodes Коды html-полей.
     * @param ICardHtmlSanitizer $htmlSanitizer Санитайзер.
     *
     * @return array<string, mixed> Очищенные поля.
     */
    public static function sanitizeHtmlFields(
        array $fields,
        array $htmlFieldCodes,
        ICardHtmlSanitizer $htmlSanitizer,
    ): array {
        foreach ($htmlFieldCodes as $fieldCode) {
            if (isset($fields[$fieldCode]) && is_string($fields[$fieldCode])) {
                $fields[$fieldCode] = $htmlSanitizer->sanitize($fields[$fieldCode]);
            }
        }

        return $fields;
    }

    /**
     * Собирает уникальные внутренние id файлов записи.
     *
     * @param CardDefinitionRecord $record Запись.
     * @param array<int, string> $imageFieldCodes Коды image-полей.
     *
     * @return array<int, int> Внутренние id файлов.
     */
    public static function collectFileIds(CardDefinitionRecord $record, array $imageFieldCodes): array
    {
        $fileIds = [];
        $imageId = $record->getImageId();
        if ($imageId !== null && $imageId > 0) {
            $fileIds[$imageId] = $imageId;
        }

        $fields = $record->getFields();
        foreach ($imageFieldCodes as $fieldCode) {
            $fileId = $fields[$fieldCode] ?? null;
            if (is_int($fileId) && $fileId > 0) {
                $fileIds[$fileId] = $fileId;
            }
        }

        return array_values($fileIds);
    }

    /**
     * Собирает JSON-вид по заранее загруженным данным.
     *
     * @param CardDefinitionRecord $record Запись.
     * @param string $ruleset Код системы правил.
     * @param array<int, string> $imageFieldCodes Коды image-полей.
     * @param array<int, FileRecord> $activeFiles Живые файлы по id.
     * @param array<string, mixed>|null $sanitizedFields Очищенные поля или null.
     *
     * @return array<string, mixed> JSON.
     */
    public static function assembleProjection(
        CardDefinitionRecord $record,
        string $ruleset,
        array $imageFieldCodes,
        array $activeFiles,
        ?array $sanitizedFields = null,
    ): array {
        $fields = $sanitizedFields ?? $record->getFields();

        return [
            'id' => $record->getId(),
            'setId' => $record->getSetId(),
            'ruleset' => $ruleset,
            'form' => $record->getForm()->value,
            'types' => $record->getTypes(),
            'name' => $record->getName(),
            'fields' => $fields,
            'imageId' => $record->getImageId(),
            'imageDisplay' => $record->getImageDisplay()->toArray(),
            'startingCards' => $record->getStartingCards(),
            'startingCounters' => $record->getStartingCounters(),
            'requiredCards' => $record->getRequiredCards(),
            'deckable' => $record->isDeckable(),
            'active' => $record->isActive(),
            'createdAt' => $record->getCreatedAt()->toUnix(),
            'updatedAt' => $record->getUpdatedAt()->toUnix(),
            'image' => self::imageSummary($record->getImageId(), $activeFiles),
            'files' => self::fieldSummaries($fields, $imageFieldCodes, $activeFiles),
        ];
    }

    /**
     * Сводка основной картинки.
     *
     * @param int|null $imageId Id картинки.
     * @param array<int, FileRecord> $activeFiles Живые файлы.
     *
     * @return array<string, mixed>|null Сводка или null.
     */
    private static function imageSummary(?int $imageId, array $activeFiles): ?array
    {
        if ($imageId === null || !isset($activeFiles[$imageId])) {
            return null;
        }

        return CardFileSummary::fromFileRecord($activeFiles[$imageId])->toArray();
    }

    /**
     * Сводки image-полей по коду поля.
     *
     * @param array<string, mixed> $fields Поля карты.
     * @param array<int, string> $imageFieldCodes Коды image-полей.
     * @param array<int, FileRecord> $activeFiles Живые файлы.
     *
     * @return array<string, array<string, mixed>> Сводки.
     */
    private static function fieldSummaries(array $fields, array $imageFieldCodes, array $activeFiles): array
    {
        $summaries = [];
        foreach ($imageFieldCodes as $fieldCode) {
            $fileId = $fields[$fieldCode] ?? null;
            if (is_int($fileId) && isset($activeFiles[$fileId])) {
                $summaries[$fieldCode] = CardFileSummary::fromFileRecord($activeFiles[$fileId])->toArray();
            }
        }

        return $summaries;
    }
}
