<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;

/**
 * Нормализация тегов NPC и экранирование подстроки для SmartTable LIKE.
 */
final class GameNpcTagNormalizer
{
    public const MAX_LENGTH = 255;

    /**
     * Приводит свободный ввод к паре code/label.
     *
     * @param array<mixed> $rawTags Сырой список тегов из JSON.
     *
     * @return array<int, array{code: string, label: string}> Уникальные теги в порядке ввода.
     *
     * @throws ActionException INVALID_PARAMS, если тип, длина или пустое значение не подходят.
     */
    public function normalize(array $rawTags): array
    {
        $tags = [];
        $seenCodes = [];
        foreach ($rawTags as $rawTag) {
            $normalized = $this->normalizeOne($rawTag);
            if ($normalized === null || isset($seenCodes[$normalized['code']])) {
                continue;
            }

            $seenCodes[$normalized['code']] = true;
            $tags[] = $normalized;
        }

        return $tags;
    }

    /**
     * Проверяет HEX-цвет тега и приводит его к upper case.
     *
     * @param mixed $rawColor Сырое значение цвета.
     *
     * @return string Цвет в формате `#RRGGBB`.
     *
     * @throws ActionException INVALID_PARAMS, если формат не HEX.
     */
    public function normalizeColor(mixed $rawColor): string
    {
        if (!is_string($rawColor) || preg_match('/^#[0-9a-fA-F]{6}$/', $rawColor) !== 1) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: color');
        }

        return strtoupper($rawColor);
    }

    /**
     * Нормализует один тег или подстроку запроса в code.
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
     * Готовит шаблон подстроки для оператора '%' SmartTable по нормализованному code.
     *
     * @param string $needle Искомая подстрока.
     *
     * @return string Шаблон с экранированными % и _.
     */
    public function likePattern(string $needle): string
    {
        return '%' . addcslashes($this->codeOf($needle), '%_\\') . '%';
    }

    /**
     * Готовит шаблон подстроки для отображаемой метки.
     *
     * @param string $needle Искомая подстрока.
     *
     * @return string Шаблон с экранированными % и _.
     */
    public function labelLikePattern(string $needle): string
    {
        return '%' . addcslashes(trim($needle), '%_\\') . '%';
    }

    /**
     * Нормализует один тег; null для пустого значения.
     *
     * @param mixed $rawTag Сырое значение.
     *
     * @return array{code: string, label: string}|null Тег или null.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function normalizeOne(mixed $rawTag): ?array
    {
        if (!is_string($rawTag)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: tags');
        }

        $label = trim($rawTag);
        if ($label === '') {
            return null;
        }

        if (mb_strlen($label) > self::MAX_LENGTH) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: tags');
        }

        $code = $this->codeOf($label);

        return $code === '' ? null : ['code' => $code, 'label' => $label];
    }
}
