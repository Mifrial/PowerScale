import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';

export interface ManifestDeck {
  sections: ManifestDeckSection[];
  uniqueField: string | null;
}
