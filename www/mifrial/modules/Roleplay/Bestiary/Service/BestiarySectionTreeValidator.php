<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Roleplay\Bestiary\Dto\BestiarySectionValues;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Валидация дерева разделов пака: предел, глубина, уникальность, родители, циклы.
 */
final class BestiarySectionTreeValidator
{
    private const MAX_SECTIONS = 500;

    private const MAX_DEPTH = 5;

    /**
     * Проверяет дерево и возвращает нормализованные узлы.
     *
     * @param array<mixed> $sections Узлы входа.
     *
     * @return array<int, BestiarySectionValues> Узлы.
     *
     * @throws BestiaryInvalidException Если дерево некорректно.
     */
    public function validate(array $sections): array
    {
        if (!array_is_list($sections) || count($sections) > self::MAX_SECTIONS) {
            throw new BestiaryInvalidException('Pack sections limit is ' . self::MAX_SECTIONS);
        }

        $values = [];
        $codes = [];
        foreach ($sections as $row) {
            $section = BestiarySectionValues::fromInput($row);
            if (isset($codes[$section->code])) {
                throw new BestiaryInvalidException('Pack section code is duplicated: ' . $section->code);
            }

            $codes[$section->code] = true;
            $values[] = $section;
        }

        foreach ($values as $section) {
            $parent = $section->parentCode;
            if ($parent !== null && !isset($codes[$parent])) {
                throw new BestiaryInvalidException('Pack section parent is unknown: ' . $parent);
            }
        }

        foreach ($values as $section) {
            $seen = [$section->code => true];
            $parent = $section->parentCode;
            $depth = 1;
            while ($parent !== null) {
                if (isset($seen[$parent])) {
                    throw new BestiaryInvalidException('Pack section tree has a cycle');
                }

                $seen[$parent] = true;
                $depth++;
                if ($depth > self::MAX_DEPTH) {
                    throw new BestiaryInvalidException('Pack section tree is deeper than ' . self::MAX_DEPTH);
                }

                $parent = $this->parentOf($values, $parent);
            }
        }

        return $values;
    }

    /**
     * Родитель узла по коду.
     *
     * @param array<int, BestiarySectionValues> $sections Узлы.
     * @param string $code Код.
     *
     * @return string|null Код родителя или null.
     */
    private function parentOf(array $sections, string $code): ?string
    {
        foreach ($sections as $section) {
            if ($section->code === $code) {
                return $section->parentCode;
            }
        }

        return null;
    }
}
