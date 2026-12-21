<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;

/**
 * Проверяет и нормализует одно значение поля карты по объявлению схемы.
 */
final class CardFieldValueValidator
{
    /**
     * Создаёт валидатор.
     *
     * @param ICardHtmlSanitizer $htmlSanitizer Публичный санитайзер HTML.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardHtmlSanitizer $htmlSanitizer,
    ) {
    }

    /**
     * Проверяет тип и лимиты значения, возвращая нормализованное значение.
     *
     * @param ManifestField $field Объявление поля.
     * @param mixed $value Значение из запроса.
     *
     * @return mixed Нормализованное значение.
     *
     * @throws CardInvalidException Если тип или лимит нарушен.
     */
    public function normalize(ManifestField $field, mixed $value): mixed
    {
        return match ($field->getType()) {
            CardFieldType::TEXT => $this->normalizeText($field, $value),
            CardFieldType::NUMBER => $this->normalizeNumber($field, $value),
            CardFieldType::TAGS => $this->normalizeTags($field, $value),
            CardFieldType::BOOL => $this->normalizeBool($field, $value),
            CardFieldType::IMAGE => $this->normalizeImage($field, $value),
            CardFieldType::HTML => $this->normalizeHtml($field, $value),
            CardFieldType::TOKENS => $this->normalizeTokens($field, $value),
        };
    }

    /**
     * Требует непустое значение для обязательного поля.
     *
     * @param ManifestField $field Объявление поля.
     * @param mixed $value Нормализованное значение или null при отсутствии.
     *
     * @return void
     *
     * @throws CardInvalidException Если значение пустое.
     */
    public function assertRequired(ManifestField $field, mixed $value): void
    {
        if (!$field->isRequired()) {
            return;
        }

        if (!$this->isFilled($field, $value)) {
            $this->fail($field->getCode(), 'Card field is required');
        }
    }

    /**
     * Проверяет, считается ли значение заполненным.
     *
     * @param ManifestField $field Объявление поля.
     * @param mixed $value Значение.
     *
     * @return bool true, если значение непустое.
     */
    public function isFilled(ManifestField $field, mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        return match ($field->getType()) {
            CardFieldType::TEXT => is_string($value) && trim($value) !== '',
            CardFieldType::HTML => is_string($value) && !$this->htmlSanitizer->isEmpty($value),
            CardFieldType::NUMBER => is_int($value) || is_float($value),
            CardFieldType::TAGS => is_array($value) && $value !== [],
            CardFieldType::BOOL => is_bool($value),
            CardFieldType::IMAGE => is_int($value),
            CardFieldType::TOKENS => is_array($value) && $value !== [],
        };
    }

    /**
     * Приводит сохранённое значение тем же нормализатором для сравнения старой строки.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Сохранённое значение.
     *
     * @return mixed Нормализованное или исходное значение при нарушении.
     */
    public function normalizeStored(ManifestField $field, mixed $value): mixed
    {
        try {
            return $this->normalize($field, $value);
        } catch (CardInvalidException) {
            return $value;
        }
    }

    /**
     * Нормализует text.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return string Строка.
     *
     * @throws CardInvalidException Если значение не строка или длиннее лимита.
     */
    private function normalizeText(ManifestField $field, mixed $value): string
    {
        if (!is_string($value)) {
            $this->fail($field->getCode(), 'Card text field must be a string');
        }

        if (mb_strlen($value, 'UTF-8') > CardDefinitionLimits::TEXT_MAX) {
            $this->fail($field->getCode(), 'Card text field is too long');
        }

        return $value;
    }

    /**
     * Нормализует number.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return int|float Число.
     *
     * @throws CardInvalidException Если значение не конечное число.
     */
    private function normalizeNumber(ManifestField $field, mixed $value): int|float
    {
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $value;
        }

        $this->fail($field->getCode(), 'Card number field must be a finite number');
    }

    /**
     * Нормализует tags: trim, без пустых, без дублей, с лимитами.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return array<int, string> Признаки.
     *
     * @throws CardInvalidException Если значение не список строк или нарушены лимиты.
     */
    private function normalizeTags(ManifestField $field, mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->fail($field->getCode(), 'Card tags field must be a list');
        }

        $normalized = [];
        foreach ($value as $tag) {
            if (!is_string($tag)) {
                $this->fail($field->getCode(), 'Card tag must be a string');
            }

            $trimmed = trim($tag);
            if ($trimmed === '') {
                continue;
            }

            if (mb_strlen($trimmed, 'UTF-8') > CardDefinitionLimits::TAGS_MAX_LENGTH) {
                $this->fail($field->getCode(), 'Card tag is too long');
            }

            if (!in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        if (count($normalized) > CardDefinitionLimits::TAGS_MAX_COUNT) {
            $this->fail($field->getCode(), 'Card tags list is too long');
        }

        return $normalized;
    }

    /**
     * Нормализует tokens: список записей {definitionId, count, name} без дублей.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return array<int, array{definitionId: int, count: int, name: string}> Фишки.
     *
     * @throws CardInvalidException Если значение не список корректных записей.
     */
    private function normalizeTokens(ManifestField $field, mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->fail($field->getCode(), 'Card tokens field must be a list');
        }

        if (count($value) > CardDefinitionLimits::TOKENS_MAX_COUNT) {
            $this->fail($field->getCode(), 'Card tokens list is too long');
        }

        $normalized = [];
        $seen = [];
        foreach ($value as $entry) {
            if (
                !is_array($entry)
                || array_is_list($entry)
                || count($entry) !== 3
                || !array_key_exists('definitionId', $entry)
                || !array_key_exists('count', $entry)
                || !array_key_exists('name', $entry)
            ) {
                $this->fail($field->getCode(), 'Card token must be an object with definitionId, count and name');
            }

            $definitionId = $entry['definitionId'];
            if (!is_int($definitionId) || $definitionId < 1 || isset($seen[$definitionId])) {
                $this->fail($field->getCode(), 'Card token definition is invalid or duplicated');
            }

            $count = $entry['count'];
            if (!is_int($count) || $count < 1 || $count > CardDefinitionLimits::STARTING_COUNT_MAX) {
                $this->fail($field->getCode(), 'Card token count is invalid');
            }

            $name = $entry['name'];
            if (!is_string($name)) {
                $this->fail($field->getCode(), 'Card token name must be a string');
            }

            $name = trim($name);
            if ($name === '' || mb_strlen($name, 'UTF-8') > CardDefinitionLimits::NAME_MAX) {
                $this->fail($field->getCode(), 'Card token name is invalid');
            }

            $seen[$definitionId] = true;
            $normalized[] = ['definitionId' => $definitionId, 'count' => $count, 'name' => $name];
        }

        return $normalized;
    }

    /**
     * Нормализует bool.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return bool Флаг.
     *
     * @throws CardInvalidException Если значение не bool.
     */
    private function normalizeBool(ManifestField $field, mixed $value): bool
    {
        if (!is_bool($value)) {
            $this->fail($field->getCode(), 'Card bool field must be a bool');
        }

        return $value;
    }

    /**
     * Нормализует image: внутренний id файла или null.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return int|null Id файла или null.
     *
     * @throws CardInvalidException Если значение не положительный int и не null.
     */
    private function normalizeImage(ManifestField $field, mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (!is_int($value) || $value < 1) {
            $this->fail($field->getCode(), 'Card image field must be a file id');
        }

        return $value;
    }

    /**
     * Нормализует html: проверяет сырой лимит, санитизирует и проверяет итоговый.
     *
     * @param ManifestField $field Поле.
     * @param mixed $value Значение.
     *
     * @return string Очищенная HTML-строка.
     *
     * @throws CardInvalidException Если значение не строка или длиннее лимита.
     */
    private function normalizeHtml(ManifestField $field, mixed $value): string
    {
        if (!is_string($value)) {
            $this->fail($field->getCode(), 'Card html field must be a string');
        }

        if (mb_strlen($value, 'UTF-8') > CardDefinitionLimits::HTML_MAX) {
            $this->fail($field->getCode(), 'Card html field is too long');
        }

        $sanitized = $this->htmlSanitizer->sanitize($value);
        if (mb_strlen($sanitized, 'UTF-8') > CardDefinitionLimits::HTML_MAX) {
            $this->fail($field->getCode(), 'Card html field is too long');
        }

        return $this->htmlSanitizer->isEmpty($sanitized) ? '' : $sanitized;
    }

    /**
     * Бросает CARD_INVALID с путём поля.
     *
     * @param string $fieldCode Код поля.
     * @param string $message Текст.
     *
     * @return never
     *
     * @throws CardInvalidException Всегда.
     */
    private function fail(string $fieldCode, string $message): never
    {
        throw new CardInvalidException($message, null, ['field' => 'fields.' . $fieldCode]);
    }
}
