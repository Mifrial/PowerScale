<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Поля DTO зоны манифеста, не зависимости DI.

namespace Mifrial\Cards\Card\Dto;

use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Enum\ZoneVisibility;

/**
 * Объявление игровой зоны в режиме манифеста.
 */
final class ManifestZone
{
    /**
     * Создаёт описание зоны.
     *
     * @param string $code Код зоны.
     * @param string $title Подпись.
     * @param ZoneScope $scope Область зоны.
     * @param ZoneKind $kind Вид зоны.
     * @param ZoneVisibility $visibility Видимость.
     * @param bool $ownerOnly Только владелец стула.
     * @param bool $active Зона включена.
     * @param bool $publicFace Карты зоны видны всем независимо от face_up.
     * @param ManifestStarting $starting Стартовое наполнение.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly ZoneScope $scope,
        private readonly ZoneKind $kind,
        private readonly ZoneVisibility $visibility,
        private readonly bool $ownerOnly,
        private readonly bool $active,
        private readonly bool $publicFace,
        private readonly ManifestStarting $starting,
    ) {
    }

    /**
     * Код зоны.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись зоны.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Область зоны.
     *
     * @return ZoneScope Область.
     */
    public function getScope(): ZoneScope
    {
        return $this->scope;
    }

    /**
     * Вид зоны.
     *
     * @return ZoneKind Вид.
     */
    public function getKind(): ZoneKind
    {
        return $this->kind;
    }

    /**
     * Видимость зоны.
     *
     * @return ZoneVisibility Видимость.
     */
    public function getVisibility(): ZoneVisibility
    {
        return $this->visibility;
    }

    /**
     * Доступ только владельцу стула.
     *
     * @return bool Признак.
     */
    public function isOwnerOnly(): bool
    {
        return $this->ownerOnly;
    }

    /**
     * Зона активна.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Видны ли карты зоны всем независимо от face_up.
     *
     * Кладбище и изгнание публичны по природе зоны: их содержимое открыто,
     * даже если манифест не выставил флаг явно.
     *
     * @return bool Признак.
     */
    public function hasPublicFace(): bool
    {
        return $this->publicFace
            || $this->kind === ZoneKind::GRAVEYARD
            || $this->kind === ZoneKind::EXILE;
    }

    /**
     * Стартовое наполнение.
     *
     * @return ManifestStarting Старт.
     */
    public function getStarting(): ManifestStarting
    {
        return $this->starting;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля зоны.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'scope' => $this->scope->value,
            'kind' => $this->kind->value,
            'visibility' => $this->visibility->value,
            'ownerOnly' => $this->ownerOnly,
            'active' => $this->active,
            'publicFace' => $this->publicFace,
            'starting' => $this->starting->toArray(),
        ];
    }
}
