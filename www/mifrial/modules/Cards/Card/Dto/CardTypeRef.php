<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Ссылка на объявление типа карты в манифесте системы правил.
 */
final class CardTypeRef
{
    /**
     * Создаёт ссылку на тип.
     *
     * @param string $ruleset Код системы правил.
     * @param string $type Код типа карты.
     *
     * @return void
     */
    public function __construct(
        private readonly string $ruleset,
        private readonly string $type,
    ) {
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return $this->ruleset;
    }

    /**
     * Код типа карты.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return $this->type;
    }
}
