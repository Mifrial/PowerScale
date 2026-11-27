/** Перенос НПС в папку с CAS по actualVersion. */
export interface MoveGameNpcToFolderData {
  npcId: number;
  folderCode: string;
  expectedNpcActualVersion: number;
}
