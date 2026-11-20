<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;

/**
 * Диагностика расхождений перевода NPC: читаемые объяснения и сырые пути.
 */
final class GameNpcTranslationDiagnostics
{
    /**
     * Сколько строк объяснения показываем.
     */
    public const DETAIL_LIMIT = 5;

    /**
     * Секции листа с понятными подписями и ключами строк.
     */
    private const SECTIONS = [
        'characteristics' => 'characteristicCode',
        'resources' => 'ruleCode',
        'states' => 'stateRuleCode',
    ];

    /**
     * Читаемое объяснение двух документов: по одной строке на символ листа.
     *
     * @param array<string, mixed> $before Предыдущий документ.
     * @param array<string, mixed> $after Следующий документ.
     * @param callable|null $nameOf Разрешение кода правила в имя; null — оставить код.
     * @param int $limit Предел строк.
     *
     * @return array<int, string> Строки.
     */
    public static function explain(
        array $before,
        array $after,
        ?callable $nameOf = null,
        int $limit = self::DETAIL_LIMIT,
    ): array {
        $name = $nameOf ?? static fn (string $code): string => $code;
        $lines = [];
        foreach (self::SECTIONS as $section => $codeKey) {
            $oldRows = self::indexRows(self::sectionRows($before, $section), $section, $codeKey);
            $newRows = self::indexRows(self::sectionRows($after, $section), $section, $codeKey);
            foreach (array_unique([...array_keys($oldRows), ...array_keys($newRows)]) as $key) {
                $old = $oldRows[$key] ?? null;
                $new = $newRows[$key] ?? null;
                if ($old === $new) {
                    continue;
                }

                $line = self::describeRow($section, $key, $old, $new, $name);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }

        foreach (self::changes(self::withoutSections($before), self::withoutSections($after), PHP_INT_MAX) as $line) {
            $lines[] = $line;
        }

        if (count($lines) <= $limit) {
            return $lines;
        }

        return [
            ...array_slice($lines, 0, max(0, $limit - 1)),
            'и ещё ' . (count($lines) - $limit + 1) . ' изменений',
        ];
    }

    /**
     * Строки отличий двух документов в формате `path: было → стало`.
     *
     * @param array<string, mixed> $before Предыдущий документ.
     * @param array<string, mixed> $after Следующий документ.
     * @param int $limit Предел строк.
     *
     * @return array<int, string> Строки.
     */
    public static function changes(array $before, array $after, int $limit = self::DETAIL_LIMIT): array
    {
        $lines = [];
        self::collect($before, $after, '', $lines, $limit);

        return $lines;
    }

    /**
     * Сообщения проблем отчёта сборки.
     *
     * @param mixed $problems Проблемы.
     * @param int $limit Предел строк.
     *
     * @return array<int, string> Сообщения.
     */
    public static function problemMessages(mixed $problems, int $limit = self::DETAIL_LIMIT): array
    {
        if (!is_array($problems)) {
            return [];
        }

        $messages = [];
        foreach ($problems as $problem) {
            if (count($messages) >= $limit) {
                break;
            }

            $message = is_array($problem) ? ($problem['message'] ?? null) : $problem;
            if (is_string($message) && $message !== '') {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * Индексирует строки секции по коду, чтобы сравнивать их по смыслу, а не по индексу.
     *
     * @param mixed $rows Строки секции.
     * @param string $section Имя секции.
     * @param string $codeKey Ключ кода строки.
     *
     * @return array<string, array<string, mixed>> Строки по кодам.
     */
    private static function indexRows(mixed $rows, string $section, string $codeKey): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $indexed = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $code = $row[$codeKey] ?? null;
            $key = is_string($code) && $code !== '' ? $code : '#' . $index;
            if ($section === 'states') {
                $key .= '#' . ($row['id'] ?? $index);
            }

            if (isset($indexed[$key])) {
                $key .= '#' . $index;
            }

            $indexed[$key] = $row;
        }

        return $indexed;
    }

    /**
     * Достаёт секцию листа из документа.
     *
     * @param array<string, mixed> $doc Документ.
     * @param string $section Имя секции.
     *
     * @return mixed Строки секции.
     */
    private static function sectionRows(array $doc, string $section): mixed
    {
        return $doc['sheet'][$section] ?? null;
    }

    /**
     * Убирает объяснённые секции из документа для сырого остатка.
     *
     * @param array<string, mixed> $doc Документ.
     *
     * @return array<string, mixed> Документ без объяснённых секций.
     */
    private static function withoutSections(array $doc): array
    {
        $sheet = $doc['sheet'] ?? null;
        if (is_array($sheet)) {
            foreach (array_keys(self::SECTIONS) as $section) {
                unset($sheet[$section]);
            }

            $doc['sheet'] = $sheet;
        }

        return $doc;
    }

    /**
     * Описывает отличия одной строки листа.
     *
     * @param string $section Имя секции.
     * @param string $key Ключ строки.
     * @param array<string, mixed>|null $old Предыдущая строка.
     * @param array<string, mixed>|null $new Следующая строка.
     * @param callable $nameOf Разрешение кода правила в имя.
     *
     * @return string Строка объяснения или пусто, если отличий нет.
     */
    private static function describeRow(
        string $section,
        string $key,
        ?array $old,
        ?array $new,
        callable $nameOf,
    ): string {
        $label = self::rowLabel($section, $old ?? $new ?? [], $key, $nameOf);
        if ($old === null) {
            return $label . ': добавлено';
        }

        if ($new === null) {
            return $label . ': удалено';
        }

        $parts = [];
        if ($section === 'characteristics') {
            self::addScalar($parts, $old, $new, 'delta', 'поправка (сумма модификаторов)', 'оч.', true);
            self::addPoints($parts, $old, $new);
            self::addEntries($parts, $old, $new, 'modifiers', 'поправки', $nameOf);
        } elseif ($section === 'resources') {
            self::addScalar($parts, $old, $new, 'base', 'базовый лимит');
            self::addScalar($parts, $old, $new, 'current', 'текущее значение');
            self::addEntries($parts, $old, $new, 'bonuses', 'поправки к лимиту', $nameOf);
        } else {
            self::addScalar($parts, $old, $new, 'value', 'значение');
        }

        foreach (self::changes(self::restRow($old, $section), self::restRow($new, $section), PHP_INT_MAX) as $raw) {
            $parts[] = $raw;
        }

        return $parts === [] ? '' : $label . ': ' . implode('; ', $parts);
    }

    /**
     * Оставляет в строке только поля без понятной подписи.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $section Имя секции.
     *
     * @return array<string, mixed> Остаток полей.
     */
    private static function restRow(array $row, string $section): array
    {
        $known = match ($section) {
            'characteristics' => ['characteristicCode', 'ruleCode', 'base', 'value', 'delta', 'modifiers'],
            'resources' => ['ruleCode', 'base', 'current', 'bonuses'],
            default => ['id', 'stateRuleCode', 'value', 'maim', 'runtime'],
        };

        return array_diff_key($row, array_flip($known));
    }

    /**
     * Подписывает строку листа именем правила из документа.
     *
     * @param string $section Имя секции.
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ строки.
     * @param callable $nameOf Разрешение кода правила в имя.
     *
     * @return string Подпись.
     */
    private static function rowLabel(string $section, array $row, string $key, callable $nameOf): string
    {
        if ($section === 'states') {
            $code = $row['stateRuleCode'] ?? null;
            $label = is_string($code) && $code !== '' ? $nameOf($code) : $key;
            $id = $row['id'] ?? null;

            return is_int($id) ? '«' . $label . '» #' . $id : '«' . $label . '»';
        }

        $code = $section === 'characteristics'
            ? ($row['characteristicCode'] ?? $row['ruleCode'] ?? null)
            : ($row['ruleCode'] ?? null);

        return is_string($code) && $code !== '' ? $nameOf($code) : $key;
    }

    /**
     * Добавляет объяснение скалярного поля.
     *
     * @param array<int, string> $parts Части строки.
     * @param array<string, mixed> $old Предыдущая строка.
     * @param array<string, mixed> $new Следующая строка.
     * @param string $key Ключ поля.
     * @param string $label Подпись поля.
     * @param string $unit Единица измерения.
     * @param bool $signed Показывать знак плюса.
     *
     * @return void
     */
    private static function addScalar(
        array &$parts,
        array $old,
        array $new,
        string $key,
        string $label,
        string $unit = '',
        bool $signed = false,
    ): void {
        $before = $old[$key] ?? null;
        $after = $new[$key] ?? null;
        if ($before === $after) {
            return;
        }

        $parts[] = $label . ': ' . self::displayNumber($before, $signed)
            . ' → ' . self::displayNumber($after, $signed)
            . ($unit === '' ? '' : ' ' . $unit);
    }

    /**
     * Добавляет объяснение итогового значения характеристики в очках.
     *
     * @param array<int, string> $parts Части строки.
     * @param array<string, mixed> $old Предыдущая строка.
     * @param array<string, mixed> $new Следующая строка.
     *
     * @return void
     */
    private static function addPoints(array &$parts, array $old, array $new): void
    {
        $before = self::points($old);
        $after = self::points($new);
        if ($before === $after) {
            return;
        }

        if ($before === null || $after === null) {
            $parts[] = 'итог: ' . self::display($old['value'] ?? null)
                . ' → ' . self::display($new['value'] ?? null);

            return;
        }

        $parts[] = 'итог: ' . $before . ' → ' . $after . ' оч. (база + 3×размер)';
    }

    /**
     * Переводит размерное значение характеристики в очки шкалы.
     *
     * @param array<string, mixed> $row Строка характеристики.
     *
     * @return int|null Очки или null, если форма битая.
     */
    private static function points(array $row): ?int
    {
        $value = $row['value'] ?? null;
        if (!is_array($value) || !is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
            return null;
        }

        return $value['base'] + CharacteristicNumber::BASE_STEP * $value['size'];
    }

    /**
     * Добавляет объяснение списка поправок по Правилам-источникам.
     *
     * @param array<int, string> $parts Части строки.
     * @param array<string, mixed> $old Предыдущая строка.
     * @param array<string, mixed> $new Следующая строка.
     * @param string $key Ключ списка.
     * @param string $label Подпись списка.
     * @param callable $nameOf Разрешение кода правила в имя.
     *
     * @return void
     */
    private static function addEntries(
        array &$parts,
        array $old,
        array $new,
        string $key,
        string $label,
        callable $nameOf,
    ): void {
        $before = self::entryMap($old[$key] ?? null);
        $after = self::entryMap($new[$key] ?? null);
        $changes = [];
        foreach ($before as $code => $delta) {
            if (array_key_exists($code, $after)) {
                if ($after[$code] !== $delta) {
                    $changes[] = '«' . $nameOf($code) . '» ' . self::signedNumber($delta)
                        . ' → ' . self::signedNumber($after[$code]);
                }

                unset($after[$code]);

                continue;
            }

            $changes[] = '«' . $nameOf($code) . '» ' . self::signedNumber($delta) . ' убрана';
        }

        foreach ($after as $code => $delta) {
            $changes[] = '«' . $nameOf($code) . '» ' . self::signedNumber($delta) . ' добавлена';
        }

        if ($changes !== []) {
            $parts[] = $label . ': ' . implode(', ', $changes);
        }
    }

    /**
     * Собирает вклады поправок по кодам правил-источников.
     *
     * @param mixed $rows Список поправок.
     *
     * @return array<string, int> Вклады по кодам.
     */
    private static function entryMap(mixed $rows): array
    {
        $map = [];
        if (!is_array($rows)) {
            return $map;
        }

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $code = $row['sourceRuleCode'] ?? null;
            $key = is_string($code) && $code !== '' ? $code : '#' . $index;
            $delta = $row['delta'] ?? 0;
            $map[$key] = ($map[$key] ?? 0) + (is_int($delta) ? $delta : 0);
        }

        return $map;
    }

    /**
     * Число со знаком плюса для поправок.
     *
     * @param int $value Число.
     *
     * @return string Текст.
     */
    private static function signedNumber(int $value): string
    {
        return $value > 0 ? '+' . $value : (string) $value;
    }

    /**
     * Число или «нет» с необязательным знаком плюса.
     *
     * @param mixed $value Значение.
     * @param bool $signed Показывать знак плюса.
     *
     * @return string Текст.
     */
    private static function displayNumber(mixed $value, bool $signed): string
    {
        if ($value === null) {
            return 'нет';
        }

        if (is_int($value)) {
            return $signed ? self::signedNumber($value) : (string) $value;
        }

        return self::display($value);
    }

    /**
     * Рекурсивный обход расхождений.
     *
     * @param mixed $before Предыдущее значение.
     * @param mixed $after Следующее значение.
     * @param string $path Путь.
     * @param array<int, string> $lines Строки.
     * @param int $limit Предел строк.
     *
     * @return void
     */
    private static function collect(mixed $before, mixed $after, string $path, array &$lines, int $limit): void
    {
        if (count($lines) >= $limit) {
            return;
        }

        if (is_array($before) && is_array($after)) {
            $keys = array_unique([...array_keys($before), ...array_keys($after)]);
            foreach ($keys as $key) {
                if (count($lines) >= $limit) {
                    return;
                }

                $child = self::childPath($path, $key);
                if (!array_key_exists($key, $before)) {
                    $lines[] = $child . ': добавлено';

                    continue;
                }

                if (!array_key_exists($key, $after)) {
                    $lines[] = $child . ': удалено';

                    continue;
                }

                self::collect($before[$key], $after[$key], $child, $lines, $limit);
            }

            return;
        }

        if ($before === $after) {
            return;
        }

        $lines[] = $path . ': ' . self::display($before) . ' → ' . self::display($after);
    }

    /**
     * Путь до дочернего значения.
     *
     * @param string $path Родительский путь.
     * @param int|string $key Ключ.
     *
     * @return string Путь.
     */
    private static function childPath(string $path, int|string $key): string
    {
        if (is_int($key)) {
            return $path . '[' . $key . ']';
        }

        return $path === '' ? $key : $path . '.' . $key;
    }

    /**
     * Безопасное текстовое представление значения.
     *
     * @param mixed $value Значение.
     *
     * @return string Текст.
     */
    private static function display(mixed $value): string
    {
        if (is_array($value)) {
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);
            $text = is_string($json) ? $json : '[?]';
        } elseif (is_bool($value)) {
            $text = $value ? 'true' : 'false';
        } elseif ($value === null) {
            $text = 'null';
        } else {
            $text = (string) $value;
        }

        if (mb_strlen($text) > 40) {
            return mb_substr($text, 0, 37) . '…';
        }

        return $text;
    }
}
