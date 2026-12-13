import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Пять базовых видов моделек в порядке отображения. */
export const STANDEE_VIEWS: readonly SceneStandeeView[] = ['front', 'front34', 'side', 'back34', 'back'];

/** Подписи видов для админки. */
export const STANDEE_VIEW_TITLES: Record<SceneStandeeView, string> = {
  front: 'Спереди',
  front34: 'Спереди 3/4',
  side: 'Профиль',
  back34: 'Сзади 3/4',
  back: 'Сзади',
};
