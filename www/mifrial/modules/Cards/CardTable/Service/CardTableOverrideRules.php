<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use JsonException;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Core\File\Interface\Service\IFiles;

/**
 * Проверка и нормализация полей и значений оверрайдов экземпляра.
 */
final class CardTableOverrideRules
{
    /**
     * Создаёт правила оверрайдов.
     *
     * @param IRuleSetManifests $manifests Манифесты.
     * @param ICardDefinitions $definitions Определения.
     * @param ICardSets $sets Наборы.
     * @param IFiles $files Файлы.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $manifests,
        private readonly ICardDefinitions $definitions,
        private readonly ICardSets $sets,
        private readonly IFiles $files,
    ) {
    }

    /**
     * Нормализует код поля без проверки схемы.
     *
     * @param mixed $raw Сырой код.
     * @param string $path Поле ошибки.
     *
     * @return string Нормализованный код.
     */
    public function normalizeFieldCode(mixed $raw, string $path = 'field'): string
    {
        if (!is_string($raw)) {
            throw new CardInvalidException('Card override field is invalid', null, ['field' => $path]);
        }

        $field = trim($raw);
        if ($field === '' || mb_strlen($field, 'UTF-8') > CardTableLimits::OVERRIDE_FIELD_MAX) {
            throw new CardInvalidException('Card override field is invalid', null, ['field' => $path]);
        }

        return $field;
    }

    /**
     * Проверяет и нормализует оверрайд по схеме поля.
     *
     * @param RuleSetRecord $manifestRecord Система правил стола.
     * @param int|null $definitionId Определение экземпляра.
     * @param bool $isToken Является ли экземпляр фишкой.
     * @param mixed $fieldRaw Сырой код поля.
     * @param mixed $value Сырое значение.
     * @param mixed $untilRaw Сырая подпись срока.
     * @param string $fieldPath Путь ошибки поля.
     * @param string $valuePath Путь ошибки значения.
     * @param string $untilPath Путь ошибки срока.
     *
     * @return array{field: string, value: mixed, until: string} Нормализованный оверрайд.
     */
    public function normalizeOverride(
        RuleSetRecord $manifestRecord,
        ?int $definitionId,
        bool $isToken,
        mixed $fieldRaw,
        mixed $value,
        mixed $untilRaw,
        string $fieldPath = 'field',
        string $valuePath = 'value',
        string $untilPath = 'until',
    ): array {
        $field = $this->normalizeFieldCode($fieldRaw, $fieldPath);
        $until = $this->normalizeUntil($untilRaw, $untilPath);
        if ($field === CardTableLimits::DESTROY_AT_TURN_END && $isToken) {
            if (!is_bool($value)) {
                throw new CardInvalidException('Card destroy marker must be bool', null, ['field' => $valuePath]);
            }

            return ['field' => $field, 'value' => $value, 'until' => $until];
        }

        $fields = $this->resolveSchemaFields($manifestRecord, $definitionId);
        $manifestField = $fields[$field] ?? null;
        if (!$manifestField instanceof ManifestField) {
            throw new CardInvalidException('Card override field is unknown', null, ['field' => $fieldPath]);
        }

        $normalized = $this->normalizeValue($manifestField, $value, $valuePath);

        return ['field' => $field, 'value' => $normalized, 'until' => $until];
    }

    /**
     * Нормализует и проверяет подпись срока.
     *
     * @param mixed $raw Сырая подпись.
     * @param string $path Поле ошибки.
     *
     * @return string Подпись.
     */
    public function normalizeUntil(mixed $raw, string $path = 'until'): string
    {
        if (!is_string($raw)) {
            throw new CardInvalidException('Card override until is invalid', null, ['field' => $path]);
        }

        $until = trim($raw);
        if ($until === '' || mb_strlen($until, 'UTF-8') > CardTableLimits::OVERRIDE_UNTIL_MAX) {
            throw new CardInvalidException('Card override until is invalid', null, ['field' => $path]);
        }

        return $until;
    }

    /**
     * Поля активной схемы выбранного определения.
     *
     * @param RuleSetRecord $manifestRecord Система правил стола.
     * @param int|null $definitionId Определение.
     *
     * @return array<string, ManifestField> Поля по коду.
     */
    private function resolveSchemaFields(RuleSetRecord $manifestRecord, ?int $definitionId): array
    {
        if ($definitionId === null) {
            return [];
        }

        try {
            $definition = $this->definitions->getDefinition($definitionId, true);
        } catch (CardNotFoundException) {
            return [];
        }

        if ($definition->getForm() !== CardForm::TYPED) {
            return [];
        }

        try {
            $set = $this->sets->getSet($definition->getSetId(), true);
        } catch (CardNotFoundException) {
            return [];
        }

        if ($set->getRuleset() !== $manifestRecord->getCode()) {
            return [];
        }

        try {
            $schema = $this->manifests->resolveTypesForManifest(
                $manifestRecord->getManifest(),
                $definition->getTypes(),
                $definition->getTypes(),
            );
        } catch (CardInvalidException) {
            return [];
        }

        $fields = [];
        foreach ($schema->getFields() as $field) {
            $fields[$field->getCode()] = $field;
        }

        return $fields;
    }

    /**
     * Проверяет и нормализует значение по типу поля.
     *
     * @param ManifestField $field Поле схемы.
     * @param mixed $value Сырое значение.
     * @param string $path Поле ошибки.
     *
     * @return mixed Нормализованное значение.
     */
    private function normalizeValue(ManifestField $field, mixed $value, string $path): mixed
    {
        $this->assertJsonSafe($value, $path, 1);
        $normalized = match ($field->getType()) {
            CardFieldType::TEXT => $this->normalizeText($value, $path),
            CardFieldType::HTML => $this->normalizeHtml($value, $path),
            CardFieldType::NUMBER => $this->normalizeNumber($value, $path),
            CardFieldType::BOOL => $this->normalizeBool($value, $path),
            CardFieldType::TAGS => $this->normalizeTags($value, $path),
            CardFieldType::IMAGE => $this->normalizeImage($value, $path),
            CardFieldType::TOKENS => $this->fail($path, 'Card override field is not supported'),
        };
        $this->assertJsonSafe($normalized, $path, 1);
        $this->assertBytes($normalized, $path);

        return $normalized;
    }

    /**
     * Проверяет JSON-безопасность значения без null и объектов.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     * @param int $depth Глубина.
     *
     * @return void
     */
    private function assertJsonSafe(mixed $value, string $path, int $depth): void
    {
        if ($depth > CardTableLimits::OVERRIDE_VALUE_MAX_DEPTH) {
            $this->fail($path, 'Card override value is too deep');
        }

        if ($value === null || is_object($value) || is_resource($value)) {
            $this->fail($path, 'Card override value is not JSON-safe');
        }

        if (is_float($value) && !is_finite($value)) {
            $this->fail($path, 'Card override number is not finite');
        }

        if (!is_array($value)) {
            return;
        }

        foreach ($value as $child) {
            $this->assertJsonSafe($child, $path, $depth + 1);
        }
    }

    /**
     * Проверяет размер сериализованного значения.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return void
     */
    private function assertBytes(mixed $value, string $path): void
    {
        try {
            $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            $this->fail($path, 'Card override value cannot be encoded');
        }

        if (strlen($encoded) > CardTableLimits::OVERRIDE_VALUE_MAX_BYTES) {
            $this->fail($path, 'Card override value is too large');
        }
    }

    /**
     * Нормализует text.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return string Строка.
     */
    private function normalizeText(mixed $value, string $path): string
    {
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > CardTableLimits::TEXT_MAX) {
            $this->fail($path, 'Card override text is invalid');
        }

        return $value;
    }

    /**
     * Нормализует html.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return string HTML.
     */
    private function normalizeHtml(mixed $value, string $path): string
    {
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > CardTableLimits::HTML_MAX) {
            $this->fail($path, 'Card override html is invalid');
        }

        return $value;
    }

    /**
     * Нормализует number.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return int|float Число.
     */
    private function normalizeNumber(mixed $value, string $path): int|float
    {
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $value;
        }

        $this->fail($path, 'Card override number is invalid');
    }

    /**
     * Нормализует bool.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return bool Флаг.
     */
    private function normalizeBool(mixed $value, string $path): bool
    {
        if (!is_bool($value)) {
            $this->fail($path, 'Card override bool is invalid');
        }

        return $value;
    }

    /**
     * Нормализует tags.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return array<int, string> Признаки.
     */
    private function normalizeTags(mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->fail($path, 'Card override tags must be a list');
        }

        $normalized = [];
        foreach ($value as $tag) {
            if (!is_string($tag)) {
                $this->fail($path, 'Card override tag must be a string');
            }

            $trimmed = trim($tag);
            if ($trimmed === '') {
                continue;
            }

            if (mb_strlen($trimmed, 'UTF-8') > CardTableLimits::TAGS_MAX_LENGTH) {
                $this->fail($path, 'Card override tag is too long');
            }

            if (!in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        if (count($normalized) > CardTableLimits::TAGS_MAX_COUNT) {
            $this->fail($path, 'Card override tags list is too long');
        }

        return $normalized;
    }

    /**
     * Нормализует image: id активного файла.
     *
     * @param mixed $value Значение.
     * @param string $path Поле ошибки.
     *
     * @return int Id файла.
     */
    private function normalizeImage(mixed $value, string $path): int
    {
        if (!is_int($value) || $value < 1) {
            $this->fail($path, 'Card override image must be a file id');
        }

        $active = $this->files->activeFiles([$value]);
        if (!isset($active[$value])) {
            $this->fail($path, 'Card override image file is inactive or missing');
        }

        return $value;
    }

    /**
     * Бросает ошибку значения.
     *
     * @param string $path Поле ошибки.
     * @param string $message Текст.
     *
     * @return never
     */
    private function fail(string $path, string $message): never
    {
        throw new CardInvalidException($message, null, ['field' => $path]);
    }
}
