<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Нормализация описательных тегов существа: trim, нижний регистр, уникальность.
 */
final class BestiaryCreatureTagNormalizer
{
    public const MAX_LENGTH = 255;

    /**
     * Приводит свободный ввод к парам code/label.
     *
     * @param array<mixed> $rawTags Сырой список из JSON.
     *
     * @return array<int, array{code: string, label: string}> Уникальные теги в порядке ввода.
     *
     * @throws BestiaryInvalidException Если тип или длина тега недопустимы.
     */
    public function normalize(array $rawTags): array
    {
        $tags = [];
        $seen = [];
        foreach ($rawTags as $rawTag) {
            $tag = $this->normalizeOne($rawTag);
            if ($tag === null || isset($seen[$tag['code']])) {
                continue;
            }

            $seen[$tag['code']] = true;
            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * Нормализует строку в code тега.
     *
     * @param string $value Исходная строка.
     *
     * @return string trim + схлопывание пробелов + нижний регистр.
     */
    public function codeOf(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return mb_strtolower($collapsed ?? '', 'UTF-8');
    }

    /**
     * Один тег или null для пустого значения.
     *
     * @param mixed $rawTag Сырое значение.
     *
     * @return array{code: string, label: string}|null Тег или null.
     *
     * @throws BestiaryInvalidException Если тип или длина тега недопустимы.
     */
    private function normalizeOne(mixed $rawTag): ?array
    {
        if (!is_string($rawTag)) {
            throw new BestiaryInvalidException('Creature tag is invalid');
        }

        $label = trim($rawTag);
        if ($label === '') {
            return null;
        }

        if (mb_strlen($label) > self::MAX_LENGTH) {
            throw new BestiaryInvalidException('Creature tag is too long');
        }

        $code = $this->codeOf($label);

        return $code === '' ? null : ['code' => $code, 'label' => $label];
    }
}
