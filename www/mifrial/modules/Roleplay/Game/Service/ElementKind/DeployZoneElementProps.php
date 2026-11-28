<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\ElementKind\AbstractElementProps;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;

/**
 * Свойства зоны развёртывания: подпись и цвет заливки.
 *
 * Зона не участвует в поверхности, навигации и обзоре: она нужна только для
 * проверки расстановки и отрисовки в `preparing`.
 */
final class DeployZoneElementProps extends AbstractElementProps
{
    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     *
     * @return void
     */
    public function __construct(SceneSaveFields $fields)
    {
        parent::__construct($fields);
    }

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства зоны.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если подпись или цвет недопустимы.
     */
    public function normalize(array $props, string $path, array $shape): array
    {
        $normalized = ['label' => $this->label($props, $path . '.label')];
        $color = $this->hexColor($props, 'color', $path . '.color');
        if ($color !== null) {
            $normalized['color'] = $color;
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
}
