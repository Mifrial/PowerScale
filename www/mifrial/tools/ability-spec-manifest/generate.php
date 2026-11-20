<?php

/**
 * Генератор общего манифеста полей спеки способности.
 *
 * Источник — config/ability-spec-manifest.json. Выход — TS-константы фронта
 * и PHP-значение манифеста для бэк-гарда. `--check` только сравнивает файлы.
 */

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects

$root = dirname(__DIR__, 2);
$source = $root . '/config/ability-spec-manifest.json';
$frontDirectory = dirname($root, 2) . '/draft-front_1.2ds/src/modules/Roleplay/Rule/Constant/Ability';
$phpTarget = $root . '/modules/Roleplay/Rule/Value/AbilitySpecManifest.php';

$options = getopt('', ['check', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/ability-spec-manifest/generate.php [--check]\n");
    exit(0);
}

$raw = file_get_contents($source);
if ($raw === false) {
    fwrite(STDERR, "Не прочитан манифест: {$source}\n");
    exit(1);
}

$manifest = json_decode($raw, true);
if (!is_array($manifest) || !isset($manifest['shared'], $manifest['byType'])) {
    fwrite(STDERR, "Манифест должен содержать shared и byType\n");
    exit(1);
}

/**
 * Строит объявление TS-массива с переносами по ширине Prettier.
 *
 * @param string $name Имя поля объекта.
 * @param array<int, string> $items Ключи.
 *
 * @return string Строка объявления.
 */
function tsProperty(string $name, array $items): string
{
    $inline = implode(', ', array_map(static fn (string $value): string => "'{$value}'", $items));
    $line = "  {$name}: [{$inline}],";
    if (strlen($line) <= 120) {
        return $line;
    }

    $lines = ["  {$name}: ["];
    foreach ($items as $item) {
        $lines[] = "    '{$item}',";
    }

    $lines[] = '  ],';

    return implode("\n", $lines);
}

/**
 * Собирает содержимое TS-файла манифеста типов.
 *
 * @param array<string, array<int, string>> $byType Поля по типам.
 *
 * @return string Содержимое файла.
 */
function specFieldsContent(array $byType): string
{
    $lines = [
        "import type { AbilityType } from '@/modules/Roleplay/Rule/Enum/Ability/AbilityType';",
        "import type { AbilitySpecDraft } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecDraft';",
        '',
        '/** Манифест: какие типоспецифичные поля валидны для каждого типа. */',
        'export const ABILITY_SPEC_FIELDS: Record<AbilityType, readonly (keyof AbilitySpecDraft)[]> = {',
    ];
    foreach ($byType as $type => $items) {
        $lines[] = tsProperty((string) $type, $items);
    }

    $lines[] = '};';
    $lines[] = '';

    return implode("\n", $lines);
}

/**
 * Собирает содержимое TS-файла общих полей.
 *
 * @param array<int, string> $shared Общие ключи.
 *
 * @return string Содержимое файла.
 */
function sharedKeysContent(array $shared): string
{
    $lines = [
        "import type { AbilitySpecDraft } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecDraft';",
        '',
        '/** Ключи спеки, допустимые любому типу (не чистятся сменой типа). */',
        'export const ABILITY_SHARED_SPEC_KEYS: readonly (keyof AbilitySpecDraft)[] = [',
    ];
    foreach ($shared as $key) {
        $lines[] = "  '{$key}',";
    }

    $lines[] = '];';
    $lines[] = '';

    return implode("\n", $lines);
}

/**
 * Собирает PHP-значение манифеста для бэк-гарда.
 *
 * @param array<int, string> $shared Общие ключи.
 * @param array<string, array<int, string>> $byType Поля по типам.
 *
 * @return string Содержимое файла.
 */
function phpManifestContent(array $shared, array $byType): string
{
    $lines = [
        '<?php',
        '',
        'declare(strict_types=1);',
        '',
        'namespace Mifrial\\Roleplay\\Rule\\Value;',
        '',
        '/**',
        ' * Манифест полей спеки способности, общий для PHP и фронта.',
        ' *',
        ' * Сгенерирован из config/ability-spec-manifest.json; правки вносите в источник.',
        ' */',
        'final class AbilitySpecManifest',
        '{',
    ];
    $lines = array_merge($lines, phpMethod('shared', 'общие ключи', $shared));
    $lines[] = '';
    $lines = array_merge($lines, phpMethod('byType', 'ключи по типам', $byType));
    $lines[] = '}';
    $lines[] = '';

    return implode("\n", $lines);
}

/**
 * Собирает метод PHP-манифеста.
 *
 * @param string $name Имя метода.
 * @param string $description Описание результата.
 * @param array<int|string, mixed> $value Значение.
 *
 * @return array<int, string> Строки метода.
 */
function phpMethod(string $name, string $description, array $value): array
{
    $lines = [
        '    /**',
        "     * Возвращает {$description}.",
        '     *',
        '     * @return array<string|int, mixed> Манифест.',
        '     */',
        "    public function {$name}(): array",
        '    {',
        '        return [',
    ];
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $lines[] = "            '{$key}' => [";
            foreach ($item as $entry) {
                $lines[] = "                '{$entry}',";
            }

            $lines[] = '            ],';
            continue;
        }

        $lines[] = "            '{$item}',";
    }

    $lines[] = '        ];';
    $lines[] = '    }';

    return $lines;
}

$shared = $manifest['shared'];
$byType = $manifest['byType'];
$targets = [
    $frontDirectory . '/ABILITY_SHARED_SPEC_KEYS.ts' => sharedKeysContent($shared),
    $frontDirectory . '/ABILITY_SPEC_FIELDS.ts' => specFieldsContent($byType),
    $phpTarget => phpManifestContent($shared, $byType),
];

$stale = [];
foreach ($targets as $path => $content) {
    $current = is_file($path) ? file_get_contents($path) : false;
    if ($current !== $content) {
        $stale[] = $path;
    }
}

if (isset($options['check'])) {
    if ($stale !== []) {
        fwrite(STDERR, 'Манифест устарел: ' . implode(', ', $stale) . "\n");
        exit(1);
    }

    fwrite(STDOUT, "Манифест актуален\n");
    exit(0);
}

foreach ($targets as $path => $content) {
    file_put_contents($path, $content);
    fwrite(STDOUT, "Записан {$path}\n");
}
