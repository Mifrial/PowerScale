<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use DOMText;
use Mifrial\Cards\Card\Constant\CardHtmlPolicy;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;

/**
 * Серверная очистка HTML через DOMDocument по белой политике CardHtmlPolicy.
 */
final class CardHtmlSanitizer implements ICardHtmlSanitizer
{
    private const ROOT_ID = '__card_html_root__';

    /**
     * Очищает фрагмент HTML.
     *
     * @param string $html Исходный HTML.
     *
     * @return string Очищенный HTML.
     */
    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = $this->loadDocument($html);
        if (!$document instanceof DOMDocument) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $root = $this->findRoot($document);
        if (!$root instanceof DOMElement) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $this->sanitizeChildren($root);
        $result = '';
        foreach ($root->childNodes as $child) {
            $chunk = $document->saveHTML($child);
            if (is_string($chunk)) {
                $result .= $chunk;
            }
        }

        return $result;
    }

    /**
     * Проверяет отсутствие значимого текста после очистки.
     *
     * @param string $html HTML.
     *
     * @return bool true, если текста нет.
     */
    public function isEmpty(string $html): bool
    {
        $clean = $this->sanitize($html);
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text);

        return !is_string($normalized) || $normalized === '';
    }

    /**
     * Разбирает HTML во фрагмент с UTF-8 и без сетевых загрузок.
     *
     * @param string $html HTML.
     *
     * @return DOMDocument|null Документ или null при отказе парсера.
     */
    private function loadDocument(string $html): ?DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" '
                . 'content="text/html; charset=utf-8"></head><body><div id="' . self::ROOT_ID . '">'
                . $html . '</div></body></html>';
            $loaded = $document->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded ? $document : null;
    }

    /**
     * Находит обёртку фрагмента в body.
     *
     * @param DOMDocument $document Документ.
     *
     * @return DOMElement|null Корень.
     */
    private function findRoot(DOMDocument $document): ?DOMElement
    {
        $body = $document->getElementsByTagName('body')->item(0);
        if (!$body instanceof DOMElement) {
            return null;
        }

        foreach ($body->getElementsByTagName('div') as $candidate) {
            if ($candidate->getAttribute('id') === self::ROOT_ID) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Рекурсивно очищает дочерние узлы.
     *
     * @param DOMNode $node Родитель.
     *
     * @return void
     */
    private function sanitizeChildren(DOMNode $node): void
    {
        $child = $node->firstChild;
        while ($child !== null) {
            $next = $child->nextSibling;
            $this->sanitizeNode($child);
            $child = $next;
        }
    }

    /**
     * Обрабатывает один узел: удаляет опасное, разворачивает неизвестное, чистит атрибуты.
     *
     * @param DOMNode $node Узел.
     *
     * @return void
     */
    private function sanitizeNode(DOMNode $node): void
    {
        if ($node instanceof DOMComment || $node instanceof DOMProcessingInstruction) {
            $node->parentNode?->removeChild($node);

            return;
        }

        if (!$node instanceof DOMElement) {
            if (!$node instanceof DOMText) {
                $node->parentNode?->removeChild($node);
            }

            return;
        }

        $tagName = strtolower($node->nodeName);
        if (in_array($tagName, CardHtmlPolicy::REMOVED_VOID_TAGS, true)) {
            $this->sanitizeChildren($node);
            $this->unwrap($node);

            return;
        }

        if (in_array($tagName, CardHtmlPolicy::REMOVED_TAGS, true)) {
            $node->parentNode?->removeChild($node);

            return;
        }

        if (!in_array($tagName, CardHtmlPolicy::ALLOWED_TAGS, true)) {
            $this->sanitizeChildren($node);
            $this->unwrap($node);

            return;
        }

        $this->sanitizeAttributes($node, $tagName);
        $this->sanitizeChildren($node);
    }

    /**
     * Удаляет разрешённые атрибуты с недопустимыми значениями.
     *
     * @param DOMElement $element Элемент.
     * @param string $tagName Имя тега.
     *
     * @return void
     */
    private function sanitizeAttributes(DOMElement $element, string $tagName): void
    {
        $attributeNames = [];
        foreach ($element->attributes as $attribute) {
            $attributeNames[] = $attribute->nodeName;
        }

        foreach ($attributeNames as $attributeName) {
            $name = strtolower($attributeName);
            $value = $element->getAttribute($attributeName);
            if (!$this->isAttributeAllowed($name, $tagName) || !$this->isAttributeValueValid($name, $value)) {
                $element->removeAttribute($attributeName);
                continue;
            }

            if ($name === 'href' && !$this->isSafeHref($value)) {
                $element->removeAttribute($attributeName);
            }
        }
    }

    /**
     * Проверяет, разрешён ли атрибут на теге.
     *
     * @param string $name Имя атрибута.
     * @param string $tagName Имя тега.
     *
     * @return bool true, если разрешён.
     */
    private function isAttributeAllowed(string $name, string $tagName): bool
    {
        if ($name === 'href') {
            return $tagName === 'a';
        }

        return in_array($name, CardHtmlPolicy::ALLOWED_ATTRIBUTES, true);
    }

    /**
     * Проверяет непустоту и формат значения разрешённого атрибута.
     *
     * @param string $name Имя атрибута.
     * @param string $value Значение.
     *
     * @return bool true, если значение допустимо.
     */
    private function isAttributeValueValid(string $name, string $value): bool
    {
        if (trim($value) === '') {
            return false;
        }

        if ($name === 'colspan' || $name === 'rowspan') {
            return preg_match('/^[1-9][0-9]*$/', $value) === 1;
        }

        return true;
    }

    /**
     * Проверяет href после декодирования и удаления пробелов/управляющих символов.
     *
     * @param string $href Значение href.
     *
     * @return bool true, если схема или путь безопасны.
     */
    private function isSafeHref(string $href): bool
    {
        $decoded = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/[\x00-\x20\x7f\s]+/u', '', $decoded);
        if (!is_string($normalized) || $normalized === '') {
            return false;
        }

        return preg_match(CardHtmlPolicy::SAFE_HREF_REGEXP, $normalized) === 1;
    }

    /**
     * Заменяет неизвестный тег его дочерними узлами.
     *
     * @param DOMElement $element Элемент.
     *
     * @return void
     */
    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
