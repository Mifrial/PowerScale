import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';

/**
 * Идентификатор эффекта сцены.
 *
 * Листы — запечённые спрайты; волна — шейдерный эффект, которому лист не нужен.
 * Справочник правила и сцена знают один закрытый список.
 */
export type SceneEffectId = SceneEffectSheetId | 'magic-wave';
