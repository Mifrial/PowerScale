<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

/**
 * Версия алгоритма сборки листа персонажа.
 *
 * Меняется при правках compute/validate, чтобы старые значения кэша не
 * выдавались за новый расчёт.
 */
final class CharacterComputeVersion
{
    public const VERSION = 1;
}
