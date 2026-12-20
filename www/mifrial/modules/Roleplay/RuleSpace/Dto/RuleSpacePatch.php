<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Dto;

use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;

/**
 * Частичное обновление мета мира: только переданные свойства.
 */
final class RuleSpacePatch
{
    /**
     * Строковые поля.
     *
     * @var array<int, string>
     */
    private const STRING_FIELD_NAMES = ['name', 'description', 'published_read'];

    /**
     * Поля-лимиты: int или null.
     *
     * @var array<int, string>
     */
    private const LIMIT_FIELD_NAMES = ['os_points_limit', 'or_points_limit', 'money_limit'];

    /**
     * Создаёт Patch.
     *
     * @param array<string, mixed> $values Присутствующие поля.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Проверяет ключи и типы.
     *
     * @param array<string, mixed> $values Вход.
     *
     * @return self Patch.
     *
     * @throws RuleSpaceInvalidException Если ключ, тип или лимит недопустимы.
     */
    public static function fromNormalized(array $values): self
    {
        foreach ($values as $fieldName => $fieldValue) {
            if (in_array($fieldName, self::STRING_FIELD_NAMES, true)) {
                if (!is_string($fieldValue)) {
                    throw new RuleSpaceInvalidException('Rule space patch field is invalid');
                }

                continue;
            }

            if (in_array($fieldName, self::LIMIT_FIELD_NAMES, true)) {
                if ($fieldValue !== null && (!is_int($fieldValue) || $fieldValue < 0)) {
                    throw new RuleSpaceInvalidException('Rule space patch limit is invalid');
                }

                continue;
            }

            throw new RuleSpaceInvalidException('Rule space patch field is invalid');
        }

        return new self($values);
    }

    /**
     * Присутствующие свойства.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(): array
    {
        return $this->values;
    }
}
