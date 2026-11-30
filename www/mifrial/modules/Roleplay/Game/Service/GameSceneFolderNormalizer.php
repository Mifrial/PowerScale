<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;

/**
 * Нормализация кодов папок сцен и списка кодов фильтра.
 */
final class GameSceneFolderNormalizer
{
    public const MAX_LENGTH = 64;

    /**
     * Приводит код папки к нижнему регистру и проверяет длину.
     *
     * @param string $value Исходный код.
     *
     * @return string Нормализованный код.
     *
     * @throws ActionException INVALID_PARAMS, если код пуст или длиннее 64.
     */
    public function normalizeCode(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));
        $code = mb_strtolower($collapsed ?? '', 'UTF-8');
        if ($code === '' || mb_strlen($code) > self::MAX_LENGTH) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: folderCode');
        }

        return $code;
    }
}
