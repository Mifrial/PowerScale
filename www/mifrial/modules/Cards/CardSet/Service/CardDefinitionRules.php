<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Exception\FileNotFoundException;
use Mifrial\Core\File\Interface\Service\IFileAttachments;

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
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    public function prepareCreate(CardSetRecord $set, CardDefinitionNew $new): array
    {
        $name = $this->normalizeName($new->getName());
        $form = $this->parseForm($new->getForm());
        $manifest = $this->ruleSetManifests->getByCode($set->getRuleset());
        if (!$manifest->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        if ($form === CardForm::IMAGE) {
            return $this->prepareImageCreate($new, $name);
        }

        return $this->prepareTypedCreate($set, $new, $name);
    }

    /**
     * Проверяет и нормализует полную правку определения.
     *
     * @param CardSetRecord $set Набор.
     * @param CardDefinitionRecord $current Текущая карта.
     * @param CardDefinitionPatch $patch Полная форма.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    public function prepareUpdate(CardSetRecord $set, CardDefinitionRecord $current, CardDefinitionPatch $patch): array
    {
        $name = $this->normalizeName($patch->getName());
        $form = $this->parseForm($patch->getForm());
        $types = $this->normalizeTypesList($patch->getTypes());
        $manifest = $this->ruleSetManifests->getByCode($set->getRuleset());
        if (!$manifest->isActive()) {
            return $this->prepareInactiveUpdate($set, $current, $form, $types, $name, $patch);
        }

        if ($form === CardForm::IMAGE) {
            return $this->prepareImageUpdate($current, $types, $name, $patch);
        }

        return $this->prepareTypedUpdate($set, $current, $types, $name, $patch);
    }

    /**
     * Создание карты-картинки.
     *
     * @param CardDefinitionNew $new Вход.
     * @param string $name Название.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareImageCreate(CardDefinitionNew $new, string $name): array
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
        ];
    }

    /**
     * Создание типизированной карты.
     *
     * @param CardDefinitionNew $new Вход.
     * @param string $name Название.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareTypedCreate(CardSetRecord $set, CardDefinitionNew $new, string $name): array
    {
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
        ];
    }

    /**
     * Правка карты-картинки.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<int, mixed> $types Типы входа.
     * @param string $name Название.
     * @param CardDefinitionPatch $patch Форма.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareImageUpdate(
        CardDefinitionRecord $current,
        array $types,
        string $name,
        CardDefinitionPatch $patch,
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
        ];
    }

    /**
     * Правка типизированной карты.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<int, mixed> $types Типы входа.
     * @param string $name Название.
     * @param CardDefinitionPatch $patch Форма.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareTypedUpdate(
        CardSetRecord $set,
        CardDefinitionRecord $current,
        array $types,
        string $name,
        CardDefinitionPatch $patch,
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
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareInactiveUpdate(
        CardSetRecord $set,
        CardDefinitionRecord $current,
        CardForm $form,
        array $types,
        string $name,
        CardDefinitionPatch $patch,
    ): array {
        if ($form !== $current->getForm() || $types !== $current->getTypes()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        if ($patch->getImageId() !== $current->getImageId()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        $payload = $this->fieldsPayload->parse($patch->getFields());
        if ($form === CardForm::IMAGE) {
            return $this->prepareInactiveImage($current, $payload, $name);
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
        ];
    }

    /**
     * Правка карты-картинки при выключенной системе.
     *
     * @param CardDefinitionRecord $current Текущая карта.
     * @param array<string, mixed> $payload Поля входа.
     * @param string $name Название.
     *
     * @return array{form: CardForm, types: array<int, string>, name: string,
     *     fields: array<string, mixed>, imageId: int|null} Данные.
     */
    private function prepareInactiveImage(CardDefinitionRecord $current, array $payload, string $name): array
    {
        if ($payload !== [] || $current->getFields() !== []) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        return [
            'form' => $current->getForm(),
            'types' => $current->getTypes(),
            'name' => $name,
            'fields' => $current->getFields(),
            'imageId' => $current->getImageId(),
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
}
