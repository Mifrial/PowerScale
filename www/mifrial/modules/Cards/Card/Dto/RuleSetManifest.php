<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Манифест системы правил: режимы, типы карт и типы жетонов.
 */
final class RuleSetManifest
{
    /**
     * Создаёт манифест.
     *
     * @param string $code Код системы правил.
     * @param string $title Подпись системы.
     * @param array<int, ManifestMode> $modes Режимы.
     * @param array<int, ManifestType> $types Типы карт.
     * @param array<int, ManifestTokenType> $tokenTypes Типы жетонов.
     *
     * @return void
     */
    public function __construct(
        private readonly string $code,
        private readonly string $title,
        private readonly array $modes,
        private readonly array $types,
        private readonly array $tokenTypes,
    ) {
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Подпись системы правил.
     *
     * @return string Подпись.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Режимы системы.
     *
     * @return array<int, ManifestMode> Режимы.
     */
    public function getModes(): array
    {
        return $this->modes;
    }

    /**
     * Типы карт системы.
     *
     * @return array<int, ManifestType> Типы.
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * Типы жетонов системы.
     *
     * @return array<int, ManifestTokenType> Типы жетонов.
     */
    public function getTokenTypes(): array
    {
        return $this->tokenTypes;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля манифеста.
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'modes' => array_map(static fn (ManifestMode $mode): array => $mode->toArray(), $this->modes),
            'types' => array_map(static fn (ManifestType $type): array => $type->toArray(), $this->types),
            'tokenTypes' => array_map(
                static fn (ManifestTokenType $tokenType): array => $tokenType->toArray(),
                $this->tokenTypes,
            ),
        ];
    }
}
