import type { SceneStandeeBaseView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeBaseView';

/**
 * Вид кадра моделки: пять обязательных и три опциональных для зеркальных секторов.
 * Без опционального кадра сектор зеркалит базовый вид.
 */
export type SceneStandeeView = SceneStandeeBaseView | 'front34Mirror' | 'sideMirror' | 'back34Mirror';
