<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Interface\Service;

/**
 * Публичный порт безопасной очистки HTML карточек и правил.
 */
interface ICardHtmlSanitizer
{
    /**
     * Очищает HTML, оставляя разрешённые теги, атрибуты и безопасные ссылки.
     *
     * @param string $html Исходный HTML.
     *
     * @return string Очищенный HTML.
     */
    public function sanitize(string $html): string;

    /**
     * Проверяет, остаётся ли после очистки значимый текст.
     *
     * @param string $html HTML.
     *
     * @return bool true, если текста нет.
     */
    public function isEmpty(string $html): bool;
}
