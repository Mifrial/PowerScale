<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Core\Kernel\Value\JsonObject;

/**
 * Строгий разбор `fields` как JSON-объекта-карты.
 */
final class CardFieldsPayload
{
    /**
     * Разворачивает JSON-объект или непустой ассоциативный массив.
     *
     * @param mixed $payload Значение поля fields.
     *
     * @return array<string, mixed> Карта полей.
     *
     * @throws CardInvalidException Если передан список, скаляр или null.
     */
    public function parse(mixed $payload): array
    {
        if ($payload instanceof JsonObject) {
            $unwrapped = JsonObject::unwrapValue($payload->getMembers());
            if (is_array($unwrapped)) {
                $this->assertStringKeys($unwrapped);

                return $unwrapped;
            }
        }

        if (is_array($payload) && $payload !== [] && !array_is_list($payload)) {
            $unwrapped = JsonObject::unwrapValue($payload);
            if (is_array($unwrapped)) {
                $this->assertStringKeys($unwrapped);

                return $unwrapped;
            }
        }

        throw new CardInvalidException('Card fields must be a JSON object', null, ['field' => 'fields']);
    }

    /**
     * Проверяет, что ключи карты — строки.
     *
     * @param array<int|string, mixed> $map Карта.
     *
     * @return void
     *
     * @throws CardInvalidException Если ключ не строка.
     */
    private function assertStringKeys(array $map): void
    {
        foreach (array_keys($map) as $fieldCode) {
            if (!is_string($fieldCode)) {
                throw new CardInvalidException('Card fields must be a JSON object', null, ['field' => 'fields']);
            }
        }
    }
}
