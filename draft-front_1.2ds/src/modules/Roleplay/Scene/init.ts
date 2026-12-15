import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { registerPermissionCategory } from '@/modules/Core/User/init';
import { registerMenuItem } from '@/modules/Core/UI/init';
import type { ISceneApi } from '@/modules/Roleplay/Scene/Interface/ISceneApi';
import { SCENE_PERMISSION_CATEGORY } from '@/modules/Roleplay/Scene/Constant/Permission/SCENE_PERMISSION_CATEGORY';
import { SCENES_MENU_ITEM } from '@/modules/Roleplay/Scene/Constant/Navigation/SCENES_MENU_ITEM';

export function registerSceneApi(api: ISceneApi): void {
  serviceLocator.set('Roleplay.Scene.Service.SceneApi', api);
}

export function getSceneApi(): ISceneApi {
  return serviceLocator.get('Roleplay.Scene.Service.SceneApi');
}

export function registerSceneModule(): void {
  registerPermissionCategory(SCENE_PERMISSION_CATEGORY);
  registerMenuItem(SCENES_MENU_ITEM);
}

export { useSceneEditor } from '@/modules/Roleplay/Scene/Composables/useSceneEditor';
export { useSceneRenderPreferences } from '@/modules/Roleplay/Scene/Composables/useSceneRenderPreferences';
export { SceneNavigationService, type SceneNavBody } from '@/modules/Roleplay/Scene/Service/SceneNavigationService';
export { SceneRouteService, type SceneRoutePoint } from '@/modules/Roleplay/Scene/Service/SceneRouteService';
export { SceneWorldGeometryService } from '@/modules/Roleplay/Scene/Service/SceneWorldGeometryService';
export { SceneFloorSightService } from '@/modules/Roleplay/Scene/Service/SceneFloorSightService';
export type {
  SceneFloorSightOptions,
  SceneFloorSightPoint,
  SceneFloorSightScene,
} from '@/modules/Roleplay/Scene/Service/SceneFloorSightService';
export type { ScenePortalKind, ScenePortalLink } from '@/modules/Roleplay/Scene/Dto/ScenePortalLink';
export type { SceneWorldPoint } from '@/modules/Roleplay/Scene/Dto/SceneWorldPoint';
export { SceneUnits } from '@/modules/Roleplay/Scene/Service/SceneUnits';
export { sceneSurfaceSpecOf, sceneSurfaceTopAt } from '@/modules/Roleplay/Scene/Service/SceneSurfaceSpec';
export { sceneSlopeElevation } from '@/modules/Roleplay/Scene/Service/SceneHeight';
export { sceneMannequinImage } from '@/modules/Roleplay/Scene/Service/SceneMannequin';
export type { SceneSurfaceSpec, SceneSurfaceEntry } from '@/modules/Roleplay/Scene/Service/SceneSurfaceSpec';
export { sceneViewportService } from '@/modules/Roleplay/Scene/Service/Instance/sceneViewportService';
export { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
export { sceneHitTestService } from '@/modules/Roleplay/Scene/Service/Instance/sceneHitTestService';
export { scenePerfTraceService } from '@/modules/Roleplay/Scene/Service/Instance/scenePerfTraceService';
export { sceneEffectSheetService } from '@/modules/Roleplay/Scene/Service/Instance/sceneEffectSheetService';
export { sceneStandeeCatalog } from '@/modules/Roleplay/Scene/Service/Instance/sceneStandeeCatalog';
export { createPixiSceneRenderer } from '@/modules/Roleplay/Scene/Service/Instance/pixiSceneRenderer';
