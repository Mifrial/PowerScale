/// <reference types="vitest" />
import { defineConfig } from 'vite';
import type { Plugin } from 'vite';
import vue from '@vitejs/plugin-vue';
import vuetify, { transformAssetUrls } from 'vite-plugin-vuetify';
import { VueMcp } from 'vite-plugin-vue-mcp';
import { resolve } from 'path';
import { COMPILER_VERSION } from './src/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { THEME_STORAGE_KEYS } from './src/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS';

const isTest = Boolean(process.env.VITEST);

/**
 * Ранний фон до монтирования Vue: inline-скрипт в index.html читает кэш темы,
 * а ключи хранилища и версия компилятора подставляются из TS-констант,
 * чтобы не дублировать их в HTML руками.
 */
function themeBootBackgroundPlugin(): Plugin {
  const placeholders = {
    lastActiveKey: '__THEME_LAST_ACTIVE_KEY__',
    scopePrefix: '__THEME_SCOPE_PREFIX__',
    compilerVersion: '__THEME_COMPILER_VERSION__',
  } as const;

  return {
    name: 'powerscale:theme-boot-background',
    transformIndexHtml: {
      order: 'pre',
      handler(html: string) {
        return html
          .split(placeholders.lastActiveKey)
          .join(THEME_STORAGE_KEYS.lastActive)
          .split(placeholders.scopePrefix)
          .join(THEME_STORAGE_KEYS.scopePrefix)
          .split(placeholders.compilerVersion)
          .join(String(COMPILER_VERSION));
      },
    },
  };
}

/** GitHub Pages отдаёт проект с /<repo>/; локальный dev остаётся на корне. */
function publicBase(): string {
  const raw = process.env.VITE_BASE ?? '/';
  if (raw === '') return '/';

  return raw.endsWith('/') ? raw : `${raw}/`;
}

export default defineConfig({
  base: publicBase(),
  plugins: [
    themeBootBackgroundPlugin(),
    vue({ template: { transformAssetUrls } }),
    vuetify({ autoImport: !isTest }),
    ...(isTest ? [] : [VueMcp()]),
  ],
  server: {
    host: 'powerscale.test.ru',
    port: 3000,
    proxy: {
      '/api': { target: 'http://powerscale.test.ru', changeOrigin: true },
    },
  },
  resolve: {
    alias: {
      '@': resolve(__dirname, 'src'),
    },
  },
  test: {
    globals: true,
    environment: 'jsdom',
    include: ['src/**/*.{test,spec}.ts', 'eslint/**/*.test.ts'],
    isolate: false,
    setupFiles: ['./src/test/setup.ts'],
  },
});
