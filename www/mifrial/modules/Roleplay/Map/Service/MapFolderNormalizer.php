<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Нормализация кодов папок библиотеки карт.
 */
final class MapFolderNormalizer
{
    public const MAX_LENGTH = 64;

    /**
     * Приводит код папки к нижнему регистру и проверяет длину.
     *
     * @param string $value Исходный код.
     *
     * @return string Нормализованный код.
     *
     * @throws MapInvalidException Если код пуст или длиннее 64.
     */
    public function normalizeCode(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));
        $code = mb_strtolower($collapsed ?? '', 'UTF-8');
        if ($code === '' || mb_strlen($code) > self::MAX_LENGTH) {
            throw new MapInvalidException('Map folder code is invalid');
        }

        return $code;
    }

    /**
     * Нормализует список кодов фильтра.
     *
     * @param array<mixed> $rawCodes Сырые коды.
     *
     * @return array<int, string> Уникальные непустые коды; '' допустим как корень.
     *
     * @throws MapInvalidException Если тип или длина кода не подходят.
     */
    public function normalizeCodes(array $rawCodes): array
    {
        $codes = [];
        foreach ($rawCodes as $rawCode) {
            if (!is_string($rawCode)) {
                throw new MapInvalidException('Map folder codes are invalid');
            }

            $code = $rawCode === '' ? '' : $this->normalizeCode($rawCode);
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }
}
