<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Аудит нейтральности production-кода Cards: DKI-контент только в seed-файлах.
 */
final class CardsNeutralityAuditTest extends TestCase
{
    private const SEED_FILES = [
        'Card/Constant/DkiManifest.php',
        'Card/Setup/SeedDkiManifestStep.php',
        'CardRules/Constant/DkiGuideSections.php',
        'CardRules/Setup/SeedDkiGuideStep.php',
    ];

    private const WIRING_FILES = [
        'Card/Setup/CardModuleSetup.php' => ['SeedDkiManifestStep'],
        'CardRules/Setup/CardRulesModuleSetup.php' => ['SeedDkiGuideStep'],
    ];

    /**
     * DKI-идентификаторы и фикстурные коды находятся только в разрешённых seed/wiring файлах.
     *
     * @return void
     */
    public function testDkiContentLivesOnlyInSeedAndWiringFiles(): void
    {
        $terms = $this->forbiddenTerms();
        $violations = [];
        foreach ($this->productionFiles() as $relative => $path) {
            $source = (string) file_get_contents($path);
            if (in_array($relative, self::SEED_FILES, true)) {
                continue;
            }

            $code = $this->strippedCode($path, $source);
            if (array_key_exists($relative, self::WIRING_FILES)) {
                $this->assertWiringFile($relative, $code);
                $allowed = self::WIRING_FILES[$relative];
                $remaining = array_values(array_diff($terms, $allowed));
                $found = $this->findTerms($code, $remaining);
                if ($found !== []) {
                    $violations[$relative] = $found;
                }
                continue;
            }

            $found = $this->findTerms($code, $terms);
            if ($found !== []) {
                $violations[$relative] = $found;
            }
        }

        self::assertSame([], $violations, 'DKI/fixture terms found in production: ' . json_encode($violations));
    }

    /**
     * Seed-файлы содержат DKI-данные, а проводка ModuleSetup — только ссылки на seed-шаги.
     *
     * @return void
     */
    public function testSeedFilesAndWiringOnly(): void
    {
        $root = $this->phpCardsRoot();
        foreach (self::SEED_FILES as $relative) {
            self::assertFileExists($root . '/' . $relative);
        }

        $manifest = (string) file_get_contents($root . '/Card/Constant/DkiManifest.php');
        self::assertStringContainsString("'code' => 'dki'", $manifest);
        self::assertStringContainsString("'code' => 'commander'", $manifest);
        $guide = (string) file_get_contents($root . '/CardRules/Constant/DkiGuideSections.php');
        self::assertStringContainsString("'ruleset' => 'dki'", $guide);
        $manifestStep = (string) file_get_contents($root . '/Card/Setup/SeedDkiManifestStep.php');
        self::assertStringContainsString('seed.dki-manifest', $manifestStep);
        $guideStep = (string) file_get_contents($root . '/CardRules/Setup/SeedDkiGuideStep.php');
        self::assertStringContainsString('seed.dki-guide', $guideStep);

        $wiring = (string) file_get_contents($root . '/Card/Setup/CardModuleSetup.php');
        self::assertStringContainsString('new SeedDkiManifestStep', $wiring);
        $rulesWiring = (string) file_get_contents($root . '/CardRules/Setup/CardRulesModuleSetup.php');
        self::assertStringContainsString('new SeedDkiGuideStep', $rulesWiring);
    }

    /**
     * Нейтральный шаблон ManifestTemplateService не содержит DKI-пресетов.
     *
     * @return void
     */
    public function testTemplateServiceUsesNeutralDefaults(): void
    {
        $path = $this->frontCardsRoot() . '/Card/Service/ManifestTemplateService.ts';
        self::assertFileExists($path);
        $source = (string) file_get_contents($path);
        $code = $this->strippedCode($path, $source);
        self::assertSame([], $this->findTerms($code, $this->forbiddenTerms()));
        foreach (["'base'", "'storage'", "'card'", "'text'", "'marker'"] as $neutral) {
            self::assertStringContainsString($neutral, $source);
        }
    }

    /**
     * В production нет ветвлений switch/match по ruleset/mode и сравнений с кодами систем.
     *
     * @return void
     */
    public function testProductionHasNoDomainCodeBranches(): void
    {
        $violations = [];
        foreach ($this->productionFiles() as $relative => $path) {
            if (in_array($relative, self::SEED_FILES, true)) {
                continue;
            }

            $code = $this->strippedCode($path, (string) file_get_contents($path));
            $fileViolations = $this->branchViolations($code);
            if ($fileViolations !== []) {
                $violations[$relative] = $fileViolations;
            }
        }

        self::assertSame([], $violations, 'Domain branches found: ' . json_encode($violations));
    }

    /**
     * Детектор ловит use/array-access/backtick/сравнения с кодами, но не нейтральные слова.
     *
     * @return void
     */
    public function testBranchAuditDetectsUsagePatternsAndIgnoresNeutralWords(): void
    {
        $detected = [
            "<?php if (\$map['health']) { return 1; }",
            "<?php if (in_array(\$code, ['attack'])) { return 1; }",
            "const ok = list.includes('description');",
            "<?php if (array_key_exists('health', \$row)) { return 1; }",
            'const field = `attack`;',
            "<?php if (\$ruleset === 'skirmish') { return 1; }",
            "<?php if (\$mode === 'raid') { return 1; }",
            "<?php if (\$mode === 'campaign') { return 1; }",
            "<?php return match (\$type) { 'vanguard' => 1 };",
            "<?php if (\$type === 'engineer') { return 1; }",
            "<?php if (\$zone === 'champion') { return 1; }",
            "<?php if (\$zone === 'squad') { return 1; }",
            "<?php if (\$zone === 'pool') { return 1; }",
        ];
        foreach ($detected as $sample) {
            self::assertNotSame([], $this->branchViolations($sample), $sample);
        }

        $neutral = [
            "<?php \$health = 10; \$attack = 2; \$description = 'ok';",
            "<?php if (\$kind === 'hand') { return 1; }",
            "<?php if (\$scope === 'table') { return 1; }",
            "<?php \$row['field'] = 'value';",
            "<?php if (\$field === 'field') { return 1; }",
            "<?php if (\$type === 'tags') { return 1; }",
            "const health = { status: 'ok' };",
            "const label = 'health check';",
            "<?php \$row = ['description' => 'UI text'];",
        ];
        foreach ($neutral as $sample) {
            self::assertSame([], $this->branchViolations($sample), $sample);
        }
        $commented = $this->strippedCode(
            'sample.php',
            "<?php\n// dki health attack description skirmish champion\n\$value = 'ok';",
        );
        self::assertSame([], $this->branchViolations($commented));
    }

    /**
     * Нарушения ветвления/использования кодов в коде.
     *
     * @param string $code Код без комментариев.
     *
     * @return array<int, string> Нарушения.
     */
    private function branchViolations(string $code): array
    {
        $forbidden = $this->forbiddenComparisonLiterals();
        $violations = [];
        if (preg_match('/\b(?:switch|match)\s*\([^)]*(?:ruleset|mode)/iu', $code) === 1) {
            $violations[] = 'switch-match-subject';
        }

        $groups = [
            'comparison' => $this->comparisonLiterals($code),
            'case' => $this->caseLiterals($code),
            'usage' => $this->usageLiterals($code),
            'array' => $this->arrayAccessLiterals($code),
            'backtick' => $this->backtickLiterals($code),
        ];
        foreach ($groups as $label => $literals) {
            foreach ($literals as $literal) {
                if (in_array(strtolower($literal), $forbidden, true)) {
                    $violations[] = $label . ':' . $literal;
                }
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * Проверяет, что в ModuleSetup остались только разрешённые wiring-ссылки на seed-шаги.
     *
     * @param string $relative Относительный путь.
     * @param string $code Код без комментариев.
     *
     * @return void
     */
    private function assertWiringFile(string $relative, string $code): void
    {
        preg_match_all('/[A-Za-z0-9_]*Dki[A-Za-z0-9_]*/', $code, $matches);
        $identifiers = array_values(array_unique($matches[0]));
        $allowed = self::WIRING_FILES[$relative] ?? [];
        self::assertSame([], array_values(array_diff($identifiers, $allowed)), $relative);
    }

    /**
     * Все production-файлы Cards (PHP без tests и фронт без тестов/моков).
     *
     * @return array<string, string> Относительный путь => абсолютный путь.
     */
    private function productionFiles(): array
    {
        $files = [];
        $this->collectFiles($this->phpCardsRoot(), ['php'], ['/tests/'], $files);
        $this->collectFiles($this->frontCardsRoot(), ['ts', 'vue'], ['/__tests__/', '/Mock/'], $files);

        return $files;
    }

    /**
     * Рекурсивно собирает файлы, исключая служебные каталоги.
     *
     * @param string $root Корень дерева.
     * @param array<int, string> $extensions Расширения.
     * @param array<int, string> $excluded Исключённые сегменты путей.
     * @param array<string, string> $files Результат.
     *
     * @return void
     */
    private function collectFiles(string $root, array $extensions, array $excluded, array &$files): void
    {
        if (!is_dir($root)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
            if (!in_array($file->getExtension(), $extensions, true)) {
                continue;
            }

            $skip = false;
            foreach ($excluded as $segment) {
                if (str_contains('/' . $relative, $segment)) {
                    $skip = true;
                    break;
                }
            }

            if (!$skip) {
                $files[$relative] = $path;
            }
        }

        ksort($files);
    }

    /**
     * Код файла без комментариев/PHPDoc.
     *
     * @param string $path Путь файла.
     * @param string $source Исходный текст.
     *
     * @return string Код.
     */
    private function strippedCode(string $path, string $source): string
    {
        if (str_ends_with($path, '.php')) {
            return $this->stripPhpComments($source);
        }

        if (str_ends_with($path, '.vue')) {
            $withoutHtmlComments = preg_replace('/<!--.*?-->/s', ' ', $source) ?? $source;
            $withoutHtmlComments = preg_replace_callback(
                '/(<script\b[^>]*>)(.*?)(<\/script>)/is',
                fn (array $matches): string => $matches[1] . $this->stripJsComments($matches[2]) . $matches[3],
                $withoutHtmlComments,
            ) ?? $withoutHtmlComments;

            return preg_replace_callback(
                '/(<style\b[^>]*>)(.*?)(<\/style>)/is',
                fn (array $matches): string => $matches[1] . preg_replace('/\/\*.*?\*\//s', ' ', $matches[2])
                    . $matches[3],
                $withoutHtmlComments,
            ) ?? $withoutHtmlComments;
        }

        return $this->stripJsComments($source);
    }

    /**
     * Удаляет комментарии PHP через токенизатор (строки сохраняются).
     *
     * @param string $source Текст.
     *
     * @return string Код.
     */
    private function stripPhpComments(string $source): string
    {
        $result = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    $result .= ' ';
                    continue;
                }

                $result .= $token[1];
            } else {
                $result .= $token;
            }
        }

        return $result;
    }

    /**
     * Удаляет // и /* * / комментарии JS/TS вне строковых литералов.
     *
     * @param string $source Текст.
     *
     * @return string Код.
     */
    private function stripJsComments(string $source): string
    {
        $result = '';
        $length = strlen($source);
        $state = 'code';
        for ($index = 0; $index < $length; ++$index) {
            $char = $source[$index];
            $next = $index + 1 < $length ? $source[$index + 1] : '';
            if ($state === 'code') {
                if ($char === '/' && $next === '/') {
                    $state = 'line';
                    ++$index;
                    continue;
                }

                if ($char === '/' && $next === '*') {
                    $state = 'block';
                    ++$index;
                    continue;
                }

                if ($char === "'" || $char === '"' || $char === '`') {
                    $state = $char;
                }

                $result .= $char;
                continue;
            }

            if ($state === 'line') {
                if ($char === "\n") {
                    $state = 'code';
                    $result .= $char;
                }
                continue;
            }

            if ($state === 'block') {
                if ($char === '*' && $next === '/') {
                    $state = 'code';
                    ++$index;
                }
                continue;
            }

            $result .= $char;
            if ($char === '\\' && $next !== '') {
                $result .= $next;
                ++$index;
                continue;
            }

            if ($char === $state) {
                $state = 'code';
            }
        }

        return $result;
    }

    /**
     * Ищет запрещённые термины с границами слов (Unicode).
     *
     * @param string $code Код.
     * @param array<int, string> $terms Термины.
     *
     * @return array<int, string> Найденные термины.
     */
    private function findTerms(string $code, array $terms): array
    {
        $quoted = array_map(static fn (string $term): string => preg_quote($term, '/'), $terms);
        usort($quoted, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));
        if ($quoted === []) {
            return [];
        }

        $pattern = '/(?<![\p{L}\p{N}_])(?:' . implode('|', $quoted) . ')(?![\p{L}\p{N}_])/iu';
        preg_match_all($pattern, $code, $matches);
        $found = [];
        foreach ($matches[0] as $match) {
            $found[strtolower($match)] = true;
        }

        return array_keys($found);
    }

    /**
     * Строковые литералы в сравнениях ===/!==/==/!=.
     *
     * @param string $code Код.
     *
     * @return array<int, string> Литералы.
     */
    private function comparisonLiterals(string $code): array
    {
        $literals = [];
        $patterns = [
            '/(?:===|!==|==|!=)\s*([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1/u',
            '/([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1\s*(?:===|!==|==|!=)/u',
        ];
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $code, $matches);
            foreach ($matches[2] as $value) {
                $literals[] = $value;
            }
        }

        return $literals;
    }

    /**
     * Строковые литералы case/ветвей match.
     *
     * @param string $code Код.
     *
     * @return array<int, string> Литералы.
     */
    private function caseLiterals(string $code): array
    {
        $literals = [];
        preg_match_all('/\bcase\s+([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1\s*:/u', $code, $cases);
        foreach ($cases[2] as $value) {
            $literals[] = $value;
        }

        if (preg_match_all('/\bmatch\s*\([^)]*\)\s*\{/u', $code, $matches, PREG_OFFSET_CAPTURE) === false) {
            return $literals;
        }

        foreach ($matches[0] as [$matched, $offset]) {
            $body = $this->balancedBlock($code, $offset + strlen($matched), '{', '}');
            preg_match_all('/([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1\s*=>/u', $body, $arms);
            foreach ($arms[2] as $value) {
                $literals[] = $value;
            }
        }

        return $literals;
    }

    /**
     * Литералы-коды в вызовах проверки состава (in_array/includes/array_key_exists и т. п.).
     *
     * @param string $code Код.
     *
     * @return array<int, string> Литералы.
     */
    private function usageLiterals(string $code): array
    {
        $literals = [];
        $pattern = '/\b(?:in_array|array_key_exists|includes|indexOf|hasOwnProperty|contains|str_contains|strpos|array_search)\s*\(/u';
        if (preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE) === false) {
            return $literals;
        }

        foreach ($matches[0] as [$matched, $offset]) {
            $arguments = $this->balancedBlock($code, $offset + strlen($matched), '(', ')');
            $literals = array_merge($literals, $this->stringLiterals($arguments));
        }

        return $literals;
    }

    /**
     * Литералы-коды в обращениях к массиву/объекту по строковому ключу.
     *
     * @param string $code Код.
     *
     * @return array<int, string> Литералы.
     */
    private function arrayAccessLiterals(string $code): array
    {
        $literals = [];
        $pattern = '/(?:[\w\)\]]|\?\.)\s*\[\s*([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1\s*\]/u';
        preg_match_all($pattern, $code, $matches);
        foreach ($matches[2] as $value) {
            $literals[] = $value;
        }

        return $literals;
    }

    /**
     * Значения backtick-литералов TS/JS.
     *
     * @param string $code Код.
     *
     * @return array<int, string> Литералы.
     */
    private function backtickLiterals(string $code): array
    {
        $literals = [];
        preg_match_all('/`((?:\\\\[^\n]|[^`])*)`/u', $code, $matches);
        foreach ($matches[1] as $value) {
            $literals[] = $value;
        }

        return $literals;
    }

    /**
     * Все строковые/backtick-литералы из фрагмента.
     *
     * @param string $text Фрагмент.
     *
     * @return array<int, string> Литералы.
     */
    private function stringLiterals(string $text): array
    {
        $literals = [];
        preg_match_all('/([\'"`])((?:\\\\[^\n]|[^\'"`])*)\1/u', $text, $matches);
        foreach ($matches[2] as $value) {
            $literals[] = $value;
        }

        return $literals;
    }

    /**
     * Извлекает блок до парной закрывающей скобки, учитывая строки.
     *
     * @param string $code Код.
     * @param int $start Позиция сразу после открывающей скобки.
     * @param string $open Открывающая скобка.
     * @param string $close Закрывающая скобка.
     *
     * @return string Содержимое блока.
     */
    private function balancedBlock(string $code, int $start, string $open, string $close): string
    {
        $depth = 1;
        $quote = null;
        $length = strlen($code);
        for ($index = $start; $index < $length; ++$index) {
            $char = $code[$index];
            if ($quote !== null) {
                if ($char === '\\') {
                    ++$index;
                    continue;
                }
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                continue;
            }
            if ($char === $open) {
                ++$depth;
            }
            if ($char === $close) {
                --$depth;
                if ($depth === 0) {
                    return substr($code, $start, $index - $start);
                }
            }
        }

        return substr($code, $start);
    }

    /**
     * Запрещённые DKI/фикстурные термины (без общих TCG-слов).
     *
     * @return array<int, string> Термины.
     */
    private function forbiddenTerms(): array
    {
        return [
            'dki',
            'commander',
            'hero',
            'talent',
            'talents',
            'creature',
            'enchantment',
            'wall',
            'necro',
            'некроконструкт',
            'mana_cost',
            'leadership_cost',
            'attack_base',
            'mana_max',
            'leadership_max',
            'abilities',
            'xp',
            'tier',
            'bond',
            'flesh',
            'bone',
            '+1/+1',
            'duel',
            'arena',
            'fighter',
            'scout',
            'DkiManifest',
            'DkiGuideSections',
            'SeedDkiManifestStep',
            'SeedDkiGuideStep',
            'DuelManifest',
            'SkirmishManifest',
            'skirmish',
            'campaign',
            'raid',
            'vanguard',
            'engineer',
            'squad',
            'discard',
            'banished',
            'champion',
            'staging',
            'shared_deck',
            'common_grave',
            'common_exile',
            'reserve',
            'pool',
            'line',
        ];
    }

    /**
     * Литералы кодов систем/режимов/типов/полей/жетонов для сравнений (нижний регистр).
     *
     * @return array<int, string> Литералы.
     */
    private function forbiddenComparisonLiterals(): array
    {
        $literals = array_map('strtolower', $this->forbiddenTerms());
        foreach ([
            'mana',
            'leadership',
            'attack',
            'health',
            'spell',
            'artifact',
            'hp',
            'level',
            'reaction',
            'shield',
            'tier',
            'bonus',
            'effect',
            'unique',
            'description',
            'power',
            'motto',
            'traits',
            'veteran',
            'emblem',
            'lore',
            'wit',
            'device',
            'life',
            'charge',
            'mark',
        ] as $common) {
            $literals[] = $common;
        }

        return array_values(array_unique($literals));
    }

    /**
     * Абсолютный путь к production PHP-дереву Cards.
     *
     * @return string Путь.
     */
    private function phpCardsRoot(): string
    {
        return dirname(__DIR__, 3) . '/Cards';
    }

    /**
     * Абсолютный путь к production-дереву фронта Cards.
     *
     * @return string Путь.
     */
    private function frontCardsRoot(): string
    {
        return dirname(__DIR__, 6) . '/draft-front_1.2ds/src/modules/Cards';
    }
}
