#!/usr/bin/env node
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { scan, THEME_RATCHET_RULES } from './scan.mjs';

const DEFAULT_ALLOWLIST_URL = new URL('./allowlist.mjs', import.meta.url);

function parseArgs(argv) {
  const options = { root: process.cwd(), listOnly: false, allowlistPath: null };

  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--list') {
      options.listOnly = true;
    } else if (arg === '--root') {
      options.root = argv[++i];
      if (!options.root) throw new Error('--root требует значение');
    } else if (arg === '--allowlist') {
      options.allowlistPath = argv[++i];
      if (!options.allowlistPath) throw new Error('--allowlist требует значение');
    } else if (arg === '--help' || arg === '-h') {
      options.help = true;
    } else {
      throw new Error(`неизвестный аргумент: ${arg}`);
    }
  }

  return options;
}

async function loadAllowlist(path) {
  const url = path ? pathToFileURL(resolve(path)) : DEFAULT_ALLOWLIST_URL;
  const module = await import(url.href);

  return module.THEME_RATCHET_ALLOWLIST ?? [];
}

function printHelp() {
  write(
    [
      'theme-ratchet: запрет hex в <style> SFC, литералов rgb/rgba и ключей темы вне канона.',
      '',
      'Использование: node tools/theme-ratchet/check.mjs [--root <dir>] [--list] [--allowlist <file>]',
      '  --root <dir>       корень сканирования (по умолчанию текущий каталог)',
      '  --list             напечатать нарушения без провала (снятие baseline)',
      '  --allowlist <file> альтернативный allowlist (для self-test)',
    ].join('\n'),
  );
}

function write(line) {
  process.stdout.write(`${line}\n`);
}

function formatViolation(violation) {
  const parts = [violation.rule, `${violation.path}:${violation.line}`];
  if (violation.key) parts.push(violation.key);
  parts.push(violation.fragment);
  if (violation.hint) parts.push(`(${violation.hint})`);

  return parts.join('  ');
}

async function main() {
  const options = parseArgs(process.argv.slice(2));
  if (options.help) {
    printHelp();

    return 0;
  }

  const root = resolve(options.root);
  const allowlist = await loadAllowlist(options.allowlistPath);
  const result = scan({ root, allowlist });

  write(`theme-ratchet: ${root}`);

  const ordered = [...result.violations].sort(
    (a, b) =>
      THEME_RATCHET_RULES.indexOf(a.rule) - THEME_RATCHET_RULES.indexOf(b.rule) ||
      a.path.localeCompare(b.path) ||
      a.line - b.line,
  );
  for (const violation of ordered) {
    write(formatViolation(violation));
  }

  for (const error of result.allowlistErrors) {
    write(`ошибка allowlist  [${error.index}]  ${error.message}`);
  }

  for (const entry of result.staleEntries) {
    const key = entry.key ? `  ${entry.key}` : '';
    write(
      `устаревшая запись allowlist  ${entry.rule}  ${entry.path}${key}  ожидалось ${entry.expected}, найдено ${entry.actual}`,
    );
  }

  const byRule = THEME_RATCHET_RULES.map((rule) => `${rule}: ${result.summary.byRule[rule]}`).join(', ');
  write(`нарушения: ${byRule}`);
  write(`allowlist: ${result.summary.allowlistEntries} записей, устаревших: ${result.summary.staleEntries}`);

  const hasFailures =
    result.violations.length > 0 || result.staleEntries.length > 0 || result.allowlistErrors.length > 0;

  if (!hasFailures) {
    write('theme-ratchet: чисто');
  }

  return hasFailures && !options.listOnly ? 1 : 0;
}

main()
  .then((code) => {
    process.exitCode = code;
  })
  .catch((error) => {
    process.stderr.write(`theme-ratchet: ${error.message}\n`);
    process.exitCode = 1;
  });
