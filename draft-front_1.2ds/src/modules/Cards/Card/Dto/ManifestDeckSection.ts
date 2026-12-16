import type { ManifestDeckFieldFilter } from '@/modules/Cards/Card/Dto/ManifestDeckFieldFilter';

export interface ManifestDeckSection {
  code: string;
  title: string;
  min: number;
  max: number;
  cardTypes: string[];
  excludeCardTypes: string[];
  fieldFilters: ManifestDeckFieldFilter[];
  maxCopies: number;
  targetZone: string;
  shuffle: boolean;
  faceUp: boolean | null;
}
