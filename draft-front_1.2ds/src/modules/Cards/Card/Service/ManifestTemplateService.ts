import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';

/**
 * Создаёт валидный стартовый манифест новой системы без кодов конкретных игр.
 */
export class ManifestTemplateService {
  /**
   * Собирает минимальный валидный манифест.
   *
   * @param code Код системы.
   * @param title Название системы.
   */
  createNew(code: string, title: string): RuleSetManifest {
    return {
      code: code.trim(),
      title: title.trim(),
      modes: [
        {
          code: 'base',
          title: 'Базовый',
          active: true,
          zones: [
            {
              code: 'storage',
              title: 'Хранилище',
              scope: 'table',
              kind: 'storage',
              visibility: 'public',
              ownerOnly: false,
              active: true,
              starting: { source: 'none' },
            },
          ],
        },
      ],
      types: [
        {
          code: 'card',
          title: 'Карта',
          active: true,
          fields: [{ code: 'text', title: 'Текст', type: 'text', required: false, active: true }],
          layout: [
            { slot: 'headerRight', fields: [] },
            { slot: 'art', fields: [] },
            { slot: 'typeLine', fields: [] },
            { slot: 'body', fields: ['text'] },
          ],
        },
      ],
      tokenTypes: [{ code: 'marker', title: 'Метка', active: true }],
    };
  }
}
