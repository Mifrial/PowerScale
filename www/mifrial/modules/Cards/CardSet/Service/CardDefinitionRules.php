<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardImageDisplay;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Exception\FileNotFoundException;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\Kernel\Value\JsonObject;

/**
 * Правила валидации формы, типов, полей и картинок определения карты.
 */
final class CardDefinitionRules
{
    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $ruleSetManifests Манифесты.
     * @param IFileAttachments $fileAttachments Проверка файлов актора.
     * @param CardFieldValueValidator $fieldValueValidator Валидатор значений.
     * @param CardFieldsPayload $fieldsPayload Строгий разбор fields.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly IFileAttachments $fileAttachments,
        private readonly CardFieldValueValidator $fieldValueValidator,
        private readonly CardFieldsPayload $fieldsPayload = new CardFieldsPayload(),
    ) {
    }

    /**
     * Проверяет и нормализует создание определения.
     *
     * @param CardSetRecord $set Набор.
     * @param CardDefinitionNew $new Вход.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay,
     *     startingCards: array<int, array{definitionId: int, count: int}>,
     *     startingCounters: array<int, array{type: string, count: int}>,
     *     requiredCards: array<int, int>, deckable: bool} Данные.
     */
    public function prepareCreate(CardSetRecord $set, CardDefinitionNew $new): array
    {
        $name = $this->normalizeName($new->getName());
        $form = $this->parseForm($new->getForm());
        $imageDisplay = $this->parseImageDisplay($new->getImageDisplay());
        $manifest = $this->ruleSetManifests->getByCode($set->getRuleset());
        if (!$manifest->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        $metadata = $this->parseMetadata(
            $manifest->getManifest(),
            $new->getStartingCards(),
            $new->getStartingCounters(),
            $new->getRequiredCards(),
            $new->getDeckable(),
            null,
        );
        $data = $form === CardForm::IMAGE
            ? $this->prepareImageCreate($new, $name, $imageDisplay)
            : $this->prepareTypedCreate($set, $new, $name, $imageDisplay);

        return [...$data, ...$metadata];
    }

    /**
     * Проверяет и нормализует полную правку определения.
     *
     * @param CardSetRecord $set Набор.
     * @param CardDefinitionRecord $current Текущая карта.
     * @param CardDefinitionPatch $patch Полная форма.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay,
     *     startingCards: array<int, array{definitionId: int, count: int}>,
     *     startingCounters: array<int, array{type: string, count: int}>,
     *     requiredCards: array<int, int>, deckable: bool} Данные.
     */
    public function prepareUpdate(CardSetRecord $set, CardDefinitionRecord $current, CardDefinitionPatch $patch): array
    {
        $name = $this->normalizeName($patch->getName());
        $form = $this->parseForm($patch->getForm());
        $imageDisplay = $this->parseImageDisplay($patch->getImageDisplay());
        $types = $this->normalizeTypesList($patch->getTypes());
        $manifest = $this->ruleSetManifests->getByCode($set->getRuleset());
        $metadata = $this->parseMetadata(
            $manifest->getManifest(),
            $patch->getStartingCards(),
            $patch->getStartingCounters(),
            $patch->getRequiredCards(),
            $patch->getDeckable(),
            $current,
        );
        if (!$manifest->isActive()) {
            $this->assertInactiveMetadataUnchanged($current, $metadata);

            return [
                ...$this->prepareInactiveUpdate($set, $current, $form, $types, $name, $imageDisplay, $patch),
                ...$metadata,
            ];
        }

        $data = $form === CardForm::IMAGE
            ? $this->prepareImageUpdate($current, $types, $name, $patch, $imageDisplay)
            : $this->prepareTypedUpdate($set, $current, $types, $name, $patch, $imageDisplay);

        return [...$data, ...$metadata];
    }

    /**
     * Создание карты-картинки.
     *
     * @param CardDefinitionNew $new Вход.
     * @param string $name Название.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareImageCreate(CardDefinitionNew $new, string $name, CardImageDisplay $imageDisplay): array
    {
        if ($new->getTypes() !== []) {
            throw new CardInvalidException('Image card must have empty types', null, ['field' => 'types']);
        }

        if ($this->fieldsPayload->parse($new->getFields()) !== []) {
            throw new CardInvalidException('Image card must have empty fields', null, ['field' => 'fields']);
        }

        $imageId = $new->getImageId();
        if ($imageId === null) {
            throw new CardInvalidException('Image card requires imageId', null, ['field' => 'imageId']);
        }

        $this->assertOwnedFile($imageId, 'imageId');

        return [
            'form' => CardForm::IMAGE,
            'types' => [],
            'name' => $name,
            'fields' => [],
            'imageId' => $imageId,
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Создание типизированной карты.
     *
     * @param CardDefinitionNew $new Вход.
     * @param string $name Название.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareTypedCreate(
        CardSetRecord $set,
        CardDefinitionNew $new,
        string $name,
        CardImageDisplay $imageDisplay,
    ): array {
        $types = $this->normalizeTypesList($new->getTypes());
        $schema = $this->ruleSetManifests->resolveTypes($set->getRuleset(), $types);
        $payload = $this->fieldsPayload->parse($new->getFields());
        $fields = $this->normalizeSchemaFields($schema, $payload, null);
        $imageId = $new->getImageId();
        if ($imageId !== null) {
            $this->assertOwnedFile($imageId, 'imageId');
        }

        return [
            'form' => CardForm::TYPED,
            'types' => $types,
            'name' => $name,
            'fields' => $fields,
            'imageId' => $imageId,
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Правка карты-картинки.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<int, mixed> $types Типы входа.
     * @param string $name Название.
     * @param CardDefinitionPatch $patch Форма.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareImageUpdate(
        CardDefinitionRecord $current,
        array $types,
        string $name,
        CardDefinitionPatch $patch,
        CardImageDisplay $imageDisplay,
    ): array {
        if ($types !== []) {
            throw new CardInvalidException('Image card must have empty types', null, ['field' => 'types']);
        }

        if ($this->fieldsPayload->parse($patch->getFields()) !== []) {
            throw new CardInvalidException('Image card must have empty fields', null, ['field' => 'fields']);
        }

        $imageId = $patch->getImageId();
        if ($imageId === null) {
            throw new CardInvalidException('Image card requires imageId', null, ['field' => 'imageId']);
        }

        if ($imageId !== $current->getImageId()) {
            $this->assertOwnedFile($imageId, 'imageId');
        }

        return [
            'form' => CardForm::IMAGE,
            'types' => [],
            'name' => $name,
            'fields' => [],
            'imageId' => $imageId,
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Правка типизированной карты.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<int, mixed> $types Типы входа.
     * @param string $name Название.
     * @param CardDefinitionPatch $patch Форма.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareTypedUpdate(
        CardSetRecord $set,
        CardDefinitionRecord $current,
        array $types,
        string $name,
        CardDefinitionPatch $patch,
        CardImageDisplay $imageDisplay,
    ): array {
        $schema = $this->ruleSetManifests->resolveTypes(
            $set->getRuleset(),
            $types,
            $current->getTypes(),
        );
        $payload = $this->fieldsPayload->parse($patch->getFields());
        $fields = $this->normalizeSchemaFields($schema, $payload, $current->getFields());
        $imageId = $patch->getImageId();
        if ($imageId !== $current->getImageId() && $imageId !== null) {
            $this->assertOwnedFile($imageId, 'imageId');
        }

        return [
            'form' => CardForm::TYPED,
            'types' => $types,
            'name' => $name,
            'fields' => $fields,
            'imageId' => $imageId,
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Правка карты при выключенной системе: только name и без изменений формы.
     *
     * @param CardSetRecord $set Набор.
     * @param CardDefinitionRecord $current Текущая карта.
     * @param CardForm $form Форма входа.
     * @param array<int, mixed> $types Типы входа.
     * @param string $name Название.
     * @param CardDefinitionPatch $patch Форма.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareInactiveUpdate(
        CardSetRecord $set,
        CardDefinitionRecord $current,
        CardForm $form,
        array $types,
        string $name,
        CardImageDisplay $imageDisplay,
        CardDefinitionPatch $patch,
    ): array {
        if ($form !== $current->getForm() || $types !== $current->getTypes()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        if ($patch->getImageId() !== $current->getImageId()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        if ($imageDisplay->toArray() !== $current->getImageDisplay()->toArray()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        $payload = $this->fieldsPayload->parse($patch->getFields());
        if ($form === CardForm::IMAGE) {
            return $this->prepareInactiveImage($current, $payload, $name, $imageDisplay);
        }

        $schema = $this->ruleSetManifests->resolveTypes(
            $set->getRuleset(),
            $current->getTypes(),
            $current->getTypes(),
        );
        $this->assertInactiveFieldsUnchanged($schema, $payload, $current);

        return [
            'form' => $current->getForm(),
            'types' => $current->getTypes(),
            'name' => $name,
            'fields' => $current->getFields(),
            'imageId' => $current->getImageId(),
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Правка карты-картинки при выключенной системе.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<string, mixed> $payload Поля входа.
     * @param string $name Название.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null, imageDisplay: CardImageDisplay} Данные.
     */
    private function prepareInactiveImage(
        CardDefinitionRecord $current,
        array $payload,
        string $name,
        CardImageDisplay $imageDisplay,
    ): array {
        if ($payload !== [] || $current->getFields() !== []) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        return [
            'form' => $current->getForm(),
            'types' => $current->getTypes(),
            'name' => $name,
            'fields' => $current->getFields(),
            'imageId' => $current->getImageId(),
            'imageDisplay' => $imageDisplay,
        ];
    }

    /**
     * Проверяет, что активные поля не изменились при выключенной системе.
     *
     * @param TypeSchema $schema Схема.
     * @param array<string, mixed> $payload Поля входа.
     * @param CardDefinitionRecord $current Текущая карта.
     *
     * @return void
     */
    private function assertInactiveFieldsUnchanged(
        TypeSchema $schema,
        array $payload,
        CardDefinitionRecord $current,
    ): void {
        $storedFields = $current->getFields();
        foreach ($schema->getFields() as $field) {
            $this->assertInactiveFieldUnchanged($field, $payload, $storedFields);
        }
    }

    /**
     * Сравнивает одно активное поле с сохранённым.
     *
     * @param ManifestField $field Поле схемы.
     * @param array<string, mixed> $payload Поля входа.
     * @param array<string, mixed> $storedFields Сохранённые поля.
     *
     * @return void
     */
    private function assertInactiveFieldUnchanged(ManifestField $field, array $payload, array $storedFields): void
    {
        $fieldCode = $field->getCode();
        $sentExists = array_key_exists($fieldCode, $payload);
        $storedExists = array_key_exists($fieldCode, $storedFields);
        $sentValue = $sentExists ? $this->fieldValueValidator->normalize($field, $payload[$fieldCode]) : null;
        $storedValue = $storedExists
            ? $this->fieldValueValidator->normalizeStored($field, $storedFields[$fieldCode])
            : null;
        if ($sentExists) {
            $this->fieldValueValidator->assertRequired($field, $sentValue);
        }

        if ($sentExists && $storedExists) {
            if ($sentValue !== $storedValue) {
                throw new CardInvalidException('Card ruleset is inactive');
            }

            return;
        }

        if ($sentExists && $this->fieldValueValidator->isFilled($field, $sentValue)) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        if ($storedExists && $this->fieldValueValidator->isFilled($field, $storedValue)) {
            throw new CardInvalidException('Card ruleset is inactive');
        }
    }

    /**
     * Нормализует активные поля карты и сохраняет stale-ключи.
     *
     * @param TypeSchema $schema Активная схема.
     * @param array<string, mixed> $payload Поля входа.
     * @param array<string, mixed>|null $currentFields Сохранённые поля для правки.
     *
     * @return array<string, mixed> Итоговая карта полей.
     */
    private function normalizeSchemaFields(TypeSchema $schema, array $payload, ?array $currentFields): array
    {
        $result = [];
        if ($currentFields !== null) {
            $activeCodes = $this->activeFieldCodes($schema);
            foreach ($currentFields as $fieldCode => $value) {
                if (!isset($activeCodes[$fieldCode])) {
                    $result[$fieldCode] = $value;
                }
            }
        } else {
            $this->assertNoUnknownFields($schema, $payload);
        }

        foreach ($schema->getFields() as $field) {
            $this->applySchemaField($field, $payload, $currentFields, $result);
        }

        return $result;
    }

    /**
     * Применяет одно поле схемы к результату.
     *
     * @param ManifestField $field Поле.
     * @param array<string, mixed> $payload Вход.
     * @param array<string, mixed>|null $currentFields Прежние поля.
     * @param array<string, mixed> $result Результат.
     *
     * @return void
     */
    private function applySchemaField(ManifestField $field, array $payload, ?array $currentFields, array &$result): void
    {
        $fieldCode = $field->getCode();
        if (!array_key_exists($fieldCode, $payload)) {
            $this->fieldValueValidator->assertRequired($field, null);

            return;
        }

        $value = $this->fieldValueValidator->normalize($field, $payload[$fieldCode]);
        $this->fieldValueValidator->assertRequired($field, $value);
        if ($field->getType()->value === 'image' && is_int($value)) {
            $this->assertImageFieldOwnership($fieldCode, $value, $currentFields);
        }

        $result[$fieldCode] = $value;
    }

    /**
     * Проверяет владение файлом image-поля при новом/изменённом id.
     *
     * @param string $fieldCode Код поля.
     * @param int $fileId Файл.
     * @param array<string, mixed>|null $currentFields Прежние поля.
     *
     * @return void
     */
    private function assertImageFieldOwnership(string $fieldCode, int $fileId, ?array $currentFields): void
    {
        if (
            $currentFields !== null
            && array_key_exists($fieldCode, $currentFields)
            && $currentFields[$fieldCode] === $fileId
        ) {
            return;
        }

        $this->assertOwnedFile($fileId, 'fields.' . $fieldCode);
    }

    /**
     * Запрещает неизвестные ключи на создании.
     *
     * @param TypeSchema $schema Схема.
     * @param array<string, mixed> $payload Поля входа.
     *
     * @return void
     */
    private function assertNoUnknownFields(TypeSchema $schema, array $payload): void
    {
        $activeCodes = $this->activeFieldCodes($schema);
        foreach (array_keys($payload) as $fieldCode) {
            if (!isset($activeCodes[$fieldCode])) {
                throw new CardInvalidException(
                    'Unknown card field: ' . (string) $fieldCode,
                    null,
                    ['field' => 'fields.' . (string) $fieldCode],
                );
            }
        }
    }

    /**
     * Индексирует коды полей схемы.
     *
     * @param TypeSchema $schema Схема.
     *
     * @return array<string, true> Коды.
     */
    private function activeFieldCodes(TypeSchema $schema): array
    {
        $codes = [];
        foreach ($schema->getFields() as $field) {
            $codes[$field->getCode()] = true;
        }

        return $codes;
    }

    /**
     * Проверяет файл через порт привязки.
     *
     * @param int $fileId Внутренний id.
     * @param string $fieldPath Путь поля для details.
     *
     * @return void
     *
     * @throws CardInvalidException Если файл чужой, архивный или отсутствует.
     */
    private function assertOwnedFile(int $fileId, string $fieldPath): void
    {
        if ($fileId < 1) {
            throw new CardInvalidException('Card file is invalid', null, ['field' => $fieldPath]);
        }

        try {
            $this->fileAttachments->requireOwnedActiveById($fileId);
        } catch (FileDeniedException | FileNotFoundException $exception) {
            throw new CardInvalidException('Card file is invalid', $exception, ['field' => $fieldPath]);
        }
    }

    /**
     * Проверяет название.
     *
     * @param string $raw Название.
     *
     * @return string Название после trim.
     *
     * @throws CardInvalidException Если пусто или длиннее лимита.
     */
    private function normalizeName(string $raw): string
    {
        $name = trim($raw);
        if ($name === '' || mb_strlen($name, 'UTF-8') > CardDefinitionLimits::NAME_MAX) {
            throw new CardInvalidException('Card definition name is invalid', null, ['field' => 'name']);
        }

        return $name;
    }

    /**
     * Разбирает и проверяет параметры показа картинки.
     *
     * @param mixed $raw Сырое значение imageDisplay.
     *
     * @return CardImageDisplay Параметры.
     *
     * @throws CardInvalidException Если формат или границы нарушены.
     */
    private function parseImageDisplay(mixed $raw): CardImageDisplay
    {
        $display = CardImageDisplay::fromNormalized($raw);
        if (!$display instanceof CardImageDisplay) {
            throw new CardInvalidException('Card image display is invalid', null, ['field' => 'imageDisplay']);
        }

        return $display;
    }

    /**
     * Разбирает форму карты.
     *
     * @param mixed $raw Сырое значение.
     *
     * @return CardForm Форма.
     *
     * @throws CardInvalidException Если форма не из image|typed.
     */
    private function parseForm(mixed $raw): CardForm
    {
        $form = is_string($raw) ? CardForm::tryFrom($raw) : null;
        if (!$form instanceof CardForm) {
            throw new CardInvalidException('Card definition form is invalid', null, ['field' => 'form']);
        }

        return $form;
    }

    /**
     * Проверяет, что types — список.
     *
     * @param array<int|string, mixed> $types Значение.
     *
     * @return array<int, mixed> Список.
     *
     * @throws CardInvalidException Если значение не список.
     */
    private function normalizeTypesList(array $types): array
    {
        if (!array_is_list($types)) {
            throw new CardInvalidException('Card types must be a list', null, ['field' => 'types']);
        }

        return $types;
    }

    /**
     * Разбирает и нормализует metadata карты (комплект, жетоны, требования, deckable).
     *
     * @param RuleSetManifest $manifest Манифест системы.
     * @param mixed $startingCards Сырые стартовые карты.
     * @param mixed $startingCounters Сырые стартовые жетоны.
     * @param mixed $requiredCards Сырые требуемые карты.
     * @param mixed $deckable Сырой deckable.
     * @param CardDefinitionRecord|null $current Текущая карта для правки.
     *
     * @return array{startingCards: array<int, array{definitionId: int, count: int}>,
     *     startingCounters: array<int, array{type: string, count: int}>,
     *     requiredCards: array<int, int>, deckable: bool} Нормализованные поля.
     */
    private function parseMetadata(
        RuleSetManifest $manifest,
        mixed $startingCards,
        mixed $startingCounters,
        mixed $requiredCards,
        mixed $deckable,
        ?CardDefinitionRecord $current,
    ): array {
        $cards = $startingCards === null
            ? ($current?->getStartingCards() ?? [])
            : $this->parseStartingCards($startingCards);
        $counters = $startingCounters === null
            ? ($current?->getStartingCounters() ?? [])
            : $this->parseStartingCounters($manifest, $startingCounters);
        $required = $requiredCards === null
            ? ($current?->getRequiredCards() ?? [])
            : $this->parseRequiredCards($requiredCards);
        $isDeckable = $deckable === null
            ? ($current?->isDeckable() ?? true)
            : $this->parseDeckable($deckable);

        return [
            'startingCards' => $cards,
            'startingCounters' => $counters,
            'requiredCards' => $required,
            'deckable' => $isDeckable,
        ];
    }

    /**
     * Запрещает изменение metadata при выключенной системе.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array{startingCards: array<int, array{definitionId: int, count: int}>,
     *     startingCounters: array<int, array{type: string, count: int}>,
     *     requiredCards: array<int, int>, deckable: bool} $metadata Новые metadata.
     *
     * @return void
     *
     * @throws CardInvalidException Если metadata изменились.
     */
    private function assertInactiveMetadataUnchanged(CardDefinitionRecord $current, array $metadata): void
    {
        if (
            $metadata['startingCards'] !== $current->getStartingCards()
            || $metadata['startingCounters'] !== $current->getStartingCounters()
            || $metadata['requiredCards'] !== $current->getRequiredCards()
            || $metadata['deckable'] !== $current->isDeckable()
        ) {
            throw new CardInvalidException('Card ruleset is inactive');
        }
    }

    /**
     * Разбирает список стартовых карт комплекта.
     *
     * @param mixed $raw Сырое значение.
     *
     * @return array<int, array{definitionId: int, count: int}> Список.
     */
    private function parseStartingCards(mixed $raw): array
    {
        $items = $this->requireList($raw, 'startingCards', 'Card starting cards must be a list');
        $result = [];
        $seen = [];
        foreach ($items as $item) {
            $map = $this->requireMap($item, 'startingCards', 'Card starting card must be an object');
            $this->assertExactKeys($map, ['definitionId', 'count'], 'startingCards');
            $definitionId = $map['definitionId'] ?? null;
            $count = $map['count'] ?? null;
            if (!is_int($definitionId) || $definitionId < 1) {
                throw new CardInvalidException('Card starting card is invalid', null, ['field' => 'startingCards']);
            }

            if (!is_int($count) || $count < 1 || $count > CardDefinitionLimits::STARTING_COUNT_MAX) {
                throw new CardInvalidException('Card starting card is invalid', null, ['field' => 'startingCards']);
            }

            if (isset($seen[$definitionId])) {
                throw new CardInvalidException('Card starting card is duplicated', null, ['field' => 'startingCards']);
            }

            $seen[$definitionId] = true;
            $result[] = ['definitionId' => $definitionId, 'count' => $count];
            if (count($result) > CardDefinitionLimits::STARTING_CARDS_MAX) {
                throw new CardInvalidException('Card starting cards are too many', null, ['field' => 'startingCards']);
            }
        }

        return $result;
    }

    /**
     * Разбирает список стартовых жетонов.
     *
     * @param RuleSetManifest $manifest Манифест системы.
     * @param mixed $raw Сырое значение.
     *
     * @return array<int, array{type: string, count: int}> Список.
     */
    private function parseStartingCounters(RuleSetManifest $manifest, mixed $raw): array
    {
        $items = $this->requireList($raw, 'startingCounters', 'Card starting counters must be a list');
        $tokenTypes = [];
        foreach ($manifest->getTokenTypes() as $tokenType) {
            $tokenTypes[$tokenType->getCode()] = true;
        }

        $result = [];
        $seen = [];
        foreach ($items as $item) {
            $map = $this->requireMap($item, 'startingCounters', 'Card starting counter must be an object');
            $this->assertExactKeys($map, ['type', 'count'], 'startingCounters');
            $type = $map['type'] ?? null;
            $count = $map['count'] ?? null;
            if (
                !is_string($type)
                || trim($type) === ''
                || mb_strlen(trim($type), 'UTF-8') > CardDefinitionLimits::COUNTER_TYPE_MAX
            ) {
                throw new CardInvalidException(
                    'Card starting counter is invalid',
                    null,
                    ['field' => 'startingCounters'],
                );
            }

            $normalizedType = trim($type);
            if (!isset($tokenTypes[$normalizedType])) {
                throw new CardInvalidException(
                    'Card starting counter type is unknown',
                    null,
                    ['field' => 'startingCounters'],
                );
            }

            if (!is_int($count) || $count < 1 || $count > CardDefinitionLimits::STARTING_COUNT_MAX) {
                throw new CardInvalidException(
                    'Card starting counter is invalid',
                    null,
                    ['field' => 'startingCounters'],
                );
            }

            if (isset($seen[$normalizedType])) {
                throw new CardInvalidException(
                    'Card starting counter is duplicated',
                    null,
                    ['field' => 'startingCounters'],
                );
            }

            $seen[$normalizedType] = true;
            $result[] = ['type' => $normalizedType, 'count' => $count];
            if (count($result) > CardDefinitionLimits::STARTING_COUNTERS_MAX) {
                throw new CardInvalidException('Card starting counters are too many', null, [
                    'field' => 'startingCounters',
                ]);
            }
        }

        return $result;
    }

    /**
     * Разбирает список требуемых карт.
     *
     * @param mixed $raw Сырое значение.
     *
     * @return array<int, int> Id.
     */
    private function parseRequiredCards(mixed $raw): array
    {
        $items = $this->requireList($raw, 'requiredCards', 'Card required cards must be a list');
        $result = [];
        $seen = [];
        foreach ($items as $id) {
            if (!is_int($id) || $id < 1) {
                throw new CardInvalidException('Card required card is invalid', null, ['field' => 'requiredCards']);
            }

            if (isset($seen[$id])) {
                throw new CardInvalidException('Card required card is duplicated', null, ['field' => 'requiredCards']);
            }

            $seen[$id] = true;
            $result[] = $id;
            if (count($result) > CardDefinitionLimits::REQUIRED_CARDS_MAX) {
                throw new CardInvalidException('Card required cards are too many', null, ['field' => 'requiredCards']);
            }
        }

        return $result;
    }

    /**
     * Разбирает deckable.
     *
     * @param mixed $raw Сырое значение.
     *
     * @return bool Флаг.
     */
    private function parseDeckable(mixed $raw): bool
    {
        if (!is_bool($raw)) {
            throw new CardInvalidException('Card deckable must be a bool', null, ['field' => 'deckable']);
        }

        return $raw;
    }

    /**
     * Требует JSON-список.
     *
     * @param mixed $raw Сырое значение.
     * @param string $field Поле.
     * @param string $message Сообщение.
     *
     * @return array<int, mixed> Список.
     */
    private function requireList(mixed $raw, string $field, string $message): array
    {
        if ($raw instanceof JsonObject || !is_array($raw) || !array_is_list($raw)) {
            throw new CardInvalidException($message, null, ['field' => $field]);
        }

        return $raw;
    }

    /**
     * Приводит элемент списка к ассоциативной карте.
     *
     * @param mixed $raw Элемент.
     * @param string $field Поле.
     * @param string $message Сообщение.
     *
     * @return array<string, mixed> Карта.
     */
    private function requireMap(mixed $raw, string $field, string $message): array
    {
        $unwrapped = JsonObject::unwrapValue($raw);
        if (!is_array($unwrapped) || ($unwrapped !== [] && array_is_list($unwrapped))) {
            throw new CardInvalidException($message, null, ['field' => $field]);
        }

        foreach (array_keys($unwrapped) as $key) {
            if (!is_string($key)) {
                throw new CardInvalidException($message, null, ['field' => $field]);
            }
        }

        return $unwrapped;
    }

    /**
     * Проверяет точный набор ключей объекта.
     *
     * @param array<string, mixed> $map Карта.
     * @param array<int, string> $keys Ключи.
     * @param string $field Поле ошибки.
     *
     * @return void
     */
    private function assertExactKeys(array $map, array $keys, string $field): void
    {
        if (count($map) !== count($keys)) {
            throw new CardInvalidException('Card metadata object has invalid keys', null, ['field' => $field]);
        }

        foreach ($keys as $key) {
            if (!array_key_exists($key, $map)) {
                throw new CardInvalidException('Card metadata object has invalid keys', null, ['field' => $field]);
            }
        }
    }
}
