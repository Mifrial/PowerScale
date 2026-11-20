/** Пара документов листа для структурированного сравнения до и после перевода. */
export interface NpcTranslationDocument {
  choices: Record<string, unknown>;
  sheet: Record<string, unknown>;
}

/** Безопасный предпросмотр перевода НПС с сервера. */
export interface NpcTranslationPreview {
  kind: string;
  problems: { message?: string }[];
  changes: string[];
  before: NpcTranslationDocument | null;
  after: NpcTranslationDocument | null;
}
