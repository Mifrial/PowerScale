<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;

/**
 * Свойства маркера локации: роль и подпись.
 */
final class MarkerElementProps implements IElementPropsNormalizer
{
    private const MARKER_ROLES = ['player_start', 'npc_spawn', 'entrance', 'exit', 'loot', 'cover'];

    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     *
     * @return void
     */
    public function __construct(private readonly SceneSaveFields $fields)
    {
    }

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства маркера.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если роль неизвестна.
     */
    public function normalize(array $props, string $path, array $shape): array
    {
        $role = $this->fields->stringOrDefault($props, 'role', $path . '.role', 'entrance');
        if (!in_array($role, self::MARKER_ROLES, true)) {
            throw new SceneInvalidException($path . '.role is unknown');
        }

        return [
            'props' => [
                'role' => $role,
                'label' => $this->fields->label($props, $path . '.label'),
            ],
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
}
