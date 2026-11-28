<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;

/**
 * Общие правила свойств элемента: значения по умолчанию и подпись.
 *
 * Нормализаторы одного типа наследуют помощники, чтобы не заводить в политике
 * второй набор скалярных полей.
 */
abstract class AbstractElementProps implements IElementPropsNormalizer
{
    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     *
     * @return void
     */
    public function __construct(protected readonly SceneSaveFields $fields)
    {
    }

    /**
     * Строка с умолчанием.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     * @param string $default Умолчание.
     *
     * @return string Значение.
     *
     * @throws SceneInvalidException Если значение не строка.
     */
    protected function stringOrDefault(array $props, string $key, string $path, string $default): string
    {
        return $this->fields->optionalStringValue($props, $key, $path) ?? $default;
    }

    /**
     * Bool с умолчанием.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     * @param bool $default Умолчание.
     *
     * @return bool Значение.
     *
     * @throws SceneInvalidException Если значение не bool.
     */
    protected function boolOrDefault(array $props, string $key, string $path, bool $default): bool
    {
        if (!array_key_exists($key, $props) || $props[$key] === null) {
            return $default;
        }

        return $this->fields->boolValue($props, $key, $path);
    }

    /**
     * Необязательный цвет `#RRGGBB`.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     *
     * @return string|null Цвет в верхнем регистре или null.
     *
     * @throws SceneInvalidException Если значение не HEX-цвет.
     */
    protected function hexColor(array $props, string $key, string $path): ?string
    {
        $color = $this->fields->optionalStringValue($props, $key, $path);
        if ($color === null) {
            return null;
        }

        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
            throw new SceneInvalidException($path . ' is not a hex color');
        }

        return strtoupper($color);
    }

    /**
     * Подпись элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Подпись.
     *
     * @throws SceneInvalidException Если подпись слишком длинная.
     */
    protected function label(array $props, string $path): string
    {
        $label = $this->fields->optionalStringValue($props, 'label', $path) ?? '';
        if (mb_strlen($label) > 255) {
            throw new SceneInvalidException($path . ' is too long');
        }

        return $label;
    }
}
