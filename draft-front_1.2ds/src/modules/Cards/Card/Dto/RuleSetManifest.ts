import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestTokenType } from '@/modules/Cards/Card/Dto/ManifestTokenType';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';

export interface RuleSetManifest {
  code: string;
  title: string;
  modes: ManifestMode[];
  types: ManifestType[];
  tokenTypes: ManifestTokenType[];
}
