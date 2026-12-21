/// <reference types="vite/client" />

declare module '*.vue' {
  import type { DefineComponent } from 'vue';
  const component: DefineComponent<{}, {}, any>;
  export default component;
}

interface Window {
  // eslint-disable-next-line @typescript-eslint/consistent-type-imports -- ambient-скрипт: top-level import превратит файл в модуль и сломает declare module '*.vue'
  __appTheme?: import('@/modules/Core/UI/Dto/Theme/AppThemeDevApi').AppThemeDevApi;
}
