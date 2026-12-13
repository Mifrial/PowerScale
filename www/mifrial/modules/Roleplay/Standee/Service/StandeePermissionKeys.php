<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

/**
 * Глобальные ключи прав наборов моделек.
 */
final class StandeePermissionKeys
{
    public const VIEW = 'standee.view';

    public const CREATE = 'standee.create';

    public const EDIT = 'standee.edit';

    public const DISABLE = 'standee.disable';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
