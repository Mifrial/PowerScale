import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';

/** Возможности движения и поворота из ревизии. */
export interface SceneMovementCatalogResult {
  capabilities: SceneMovementCapability[];
  resourceCode: string;
}
