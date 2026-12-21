<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Mifrial\Core\Kernel\Exception\ActionException;

/**
 * База ошибок тем: код плюс ветка наследников.
 */
abstract class ThemeException extends ActionException
{
}
