import { SceneEffectSheetService } from '@/modules/Roleplay/Scene/Service/SceneEffectSheetService';

/** Кэш листов эффектов общий на все рендереры: лист грузится один раз на вкладку. */
export const sceneEffectSheetService = new SceneEffectSheetService();
