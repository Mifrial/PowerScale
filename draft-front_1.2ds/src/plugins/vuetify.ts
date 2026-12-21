import { createVuetify } from 'vuetify';
import 'vuetify/styles';
import '@mdi/font/css/materialdesignicons.css';
import 'roboto-fontface/css/roboto/roboto-fontface.css';
import { ru } from 'vuetify/locale';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';

// Компоненты/директивы НЕ регистрируем глобально — их подтягивает
// vite-plugin-vuetify ({ autoImport: true }) по использованию в SFC (tree-shaking).
const vuetify = createVuetify({
  locale: {
    locale: 'ru',
    messages: { ru },
  },
  icons: { defaultSet: 'mdi' },
  theme: {
    defaultTheme: GLOBAL_DEFAULT_THEME_REF,
    themes: themeManager.getBuiltInDefinitions(),
  },
  defaults: {
    VBtn: {
      rounded: 'lg',
      variant: 'flat',
    },
    VTextField: {
      variant: 'outlined',
      density: 'comfortable',
      hideDetails: 'auto',
    },
    VCard: {
      rounded: 'lg',
      elevation: 0,
    },
  },
});

export default vuetify;
