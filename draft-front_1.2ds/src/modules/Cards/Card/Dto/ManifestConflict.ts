export interface ManifestConflict {
  kind: 'mode' | 'type' | 'zone' | 'field' | 'tokenType';
  code: string;
  modeCode?: string;
  typeCode?: string;
}
