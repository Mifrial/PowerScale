import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import { STANDEE_MIRROR_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_MIRROR_VIEWS';
import { STANDEE_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_VIEWS';

/** Все слоты кадров в порядке отображения: пять обязательных и три опциональных. */
export const STANDEE_ALL_VIEWS: readonly SceneStandeeView[] = [...STANDEE_VIEWS, ...STANDEE_MIRROR_VIEWS];
