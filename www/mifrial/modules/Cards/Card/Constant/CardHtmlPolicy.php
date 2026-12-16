<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Constant;

/**
 * Единая политика разрешённого HTML для карточек и справочника правил.
 */
final class CardHtmlPolicy
{
    /**
     * Разрешённые теги (совпадают с DESCRIPTION_HTML_CONFIG на фронте).
     *
     * @var array<int, string>
     */
    public const ALLOWED_TAGS = [
        'a',
        'aside',
        'blockquote',
        'br',
        'caption',
        'col',
        'colgroup',
        'details',
        'div',
        'em',
        'h1',
        'h2',
        'h3',
        'hr',
        'li',
        'ol',
        'p',
        'pre',
        's',
        'code',
        'strong',
        'span',
        'summary',
        'table',
        'tbody',
        'td',
        'tfoot',
        'th',
        'thead',
        'tr',
        'ul',
    ];

    /**
     * Разрешённые атрибуты; href дополнительно разрешён только у тега a.
     *
     * @var array<int, string>
     */
    public const ALLOWED_ATTRIBUTES = [
        'class',
        'colspan',
        'data-inline-label',
        'data-inline-type',
        'data-inline-value',
        'data-lore-code',
        'data-rule-code',
        'rowspan',
    ];

    /**
     * Опасные теги, удаляемые вместе с содержимым.
     *
     * @var array<int, string>
     */
    public const REMOVED_TAGS = [
        'applet',
        'audio',
        'base',
        'button',
        'canvas',
        'embed',
        'form',
        'frame',
        'frameset',
        'iframe',
        'input',
        'link',
        'math',
        'meta',
        'noscript',
        'object',
        'script',
        'select',
        'style',
        'svg',
        'template',
        'textarea',
        'title',
        'video',
    ];

    /**
     * Опасные void-теги: удаляем только сам тег, не забирая ошибочно вложенных соседей.
     *
     * @var array<int, string>
     */
    public const REMOVED_VOID_TAGS = [
        'base',
        'embed',
        'frame',
        'input',
        'link',
        'meta',
    ];

    /**
     * Единый шаблон безопасного href (синхронизирован с фронтовым санитайзером).
     *
     * @var string
     */
    public const SAFE_HREF_REGEXP = '~^(?:/(?!/)|#|https?://|mailto:|tel:)~i';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
