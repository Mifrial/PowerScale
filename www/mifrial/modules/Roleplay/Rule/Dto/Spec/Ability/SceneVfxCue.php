<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Визуальный эффект способности: что играет сцена, где и когда.
 *
 * Это форма правила, а не рендер-скрипт: тонкая настройка отрисовки живёт в
 * клиенте сцены, сервер только передаёт выбранный эффект адресатам.
 */
final class SceneVfxCue
{
    /**
     * Создаёт эффект.
     *
     * @param string $effectId Идентификатор эффекта сцены.
     * @param string $on Событие: cast или hit.
     * @param string $anchor Точка привязки: target, targets, caster или area.
     * @param float|null $scale Множитель размера или null.
     * @param float|null $delay Задержка в секундах или null.
     *
     * @return void
     */
    public function __construct(
        private readonly string $effectId,
        private readonly string $on,
        private readonly string $anchor,
        private readonly ?float $scale,
        private readonly ?float $delay,
    ) {
    }

    /**
     * Идентификатор эффекта.
     *
     * @return string Код.
     */
    public function getEffectId(): string
    {
        return $this->effectId;
    }

    /**
     * Событие способности.
     *
     * @return string cast или hit.
     */
    public function getOn(): string
    {
        return $this->on;
    }

    /**
     * Точка привязки.
     *
     * @return string target, targets, caster или area.
     */
    public function getAnchor(): string
    {
        return $this->anchor;
    }

    /**
     * Множитель размера.
     *
     * @return float|null Число или null.
     */
    public function getScale(): ?float
    {
        return $this->scale;
    }

    /**
     * Задержка.
     *
     * @return float|null Секунды или null.
     */
    public function getDelay(): ?float
    {
        return $this->delay;
    }

    /**
     * Форма для ответа клиенту.
     *
     * @return array{effectId: string, on: string, anchor: string, scale: float|null, delay: float|null} Поля.
     */
    public function toArray(): array
    {
        return [
            'effectId' => $this->effectId,
            'on' => $this->on,
            'anchor' => $this->anchor,
            'scale' => $this->scale,
            'delay' => $this->delay,
        ];
    }
}
