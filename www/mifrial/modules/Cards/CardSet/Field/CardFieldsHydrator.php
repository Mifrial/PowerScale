<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Field;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Interface\Field\IFieldHydrator;

/**
 * Гидратор `card_definition.fields`: всегда JSON-объект-карта, включая пустую.
 */
final class CardFieldsHydrator implements IFieldHydrator
{
    /**
     * Проверяет карту полей и отдаёт JSON-объект для записи.
     *
     * @param mixed $domainValue Карта полей.
     *
     * @return JsonObject JSON-объект.
     *
     * @throws FieldInvalidException Если значение не карта.
     */
    public function extract(mixed $domainValue): mixed
    {
        if (!is_array($domainValue) || ($domainValue !== [] && array_is_list($domainValue))) {
            throw new FieldInvalidException('Card fields must be a map');
        }

        foreach (array_keys($domainValue) as $fieldCode) {
            if (!is_string($fieldCode)) {
                throw new FieldInvalidException('Card fields keys must be strings');
            }
        }

        return new JsonObject($domainValue);
    }

    /**
     * Превращает JSON-объект из БД в PHP-карту полей.
     *
     * @param mixed $decodedValue Значение из JSON-колонки.
     *
     * @return array<string, mixed> Карта полей.
     *
     * @throws FieldInvalidException Если значение не JSON-объект.
     */
    public function hydrate(mixed $decodedValue): mixed
    {
        if (!$decodedValue instanceof JsonObject) {
            throw new FieldInvalidException('Card fields must be a JSON object');
        }

        $unwrapped = JsonObject::unwrapValue($decodedValue->getMembers());

        return is_array($unwrapped) ? $unwrapped : [];
    }
}
