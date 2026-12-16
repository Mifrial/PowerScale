import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutBlock } from '@/modules/Cards/Card/Dto/ManifestLayoutBlock';

export interface TypeSchema {
  fields: ManifestField[];
  blocks: ManifestLayoutBlock[];
}
