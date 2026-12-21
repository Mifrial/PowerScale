<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Repository\Support;

use Closure;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\Theme\Exception\ThemeDuplicateException;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Exception\ThemeNotFoundException;

/**
 * Ошибки строки Theme → THEME_*.
 */
final class ThemeWriteGuard
{
    /**
     * Выполняет запись и мапит ошибки строки.
     *
     * @param Closure $work Запись.
     *
     * @return mixed Результат.
     *
     * @throws ThemeDuplicateException Если нарушен unique.
     * @throws ThemeInvalidException Если поле, карта или ссылка недопустимы.
     * @throws ThemeNotFoundException Если строки нет.
     */
    public function run(Closure $work): mixed
    {
        try {
            return $work();
        } catch (UniqueConstraintException $exception) {
            throw new ThemeDuplicateException($exception);
        } catch (RowNotFoundException $exception) {
            throw new ThemeNotFoundException($exception);
        } catch (ReferenceConstraintException $exception) {
            throw new ThemeInvalidException('Theme reference is invalid', $exception);
        } catch (FieldRequiredException $exception) {
            throw new ThemeInvalidException('Theme field is required', $exception);
        } catch (FieldInvalidException $exception) {
            throw new ThemeInvalidException('Theme field is invalid', $exception);
        } catch (MapInvalidException $exception) {
            throw new ThemeInvalidException('Theme map is invalid', $exception);
        }
    }
}
