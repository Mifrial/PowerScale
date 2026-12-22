import type { SceneStandeeBaseView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeBaseView';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Пять обязательных видов моделки в порядке отображения. */
export const STANDEE_VIEWS: readonly SceneStandeeBaseView[] = ['front', 'front34', 'side', 'back34', 'back'];

/** Подписи видов для админки. */
export const STANDEE_VIEW_TITLES: Record<SceneStandeeView, string> = {
  front: 'Спереди',
  front34: 'Спереди 3/4',
  side: 'Профиль',
  back34: 'Сзади 3/4',
  back: 'Сзади',
  front34Mirror: 'Спереди 3/4 (зеркальный сектор)',
  sideMirror: 'Профиль (зеркальный сектор)',
  back34Mirror: 'Сзади 3/4 (зеркальный сектор)',
};
