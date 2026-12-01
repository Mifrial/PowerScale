import type { MapVisibility } from '@/modules/Roleplay/Map/Enum/MapVisibility';

/** Библиотека карт пользователя. */
export interface MapLibrary {
  ownerId: number;
  name: string;
  description: string;
  visibility: MapVisibility;
  /** Библиотека принадлежит текущему пользователю. */
  isOwner: boolean;
  /** Текущий пользователь может менять библиотеку и папки. */
  canEdit: boolean;
  createdAt: number;
  updatedAt: number;
}
