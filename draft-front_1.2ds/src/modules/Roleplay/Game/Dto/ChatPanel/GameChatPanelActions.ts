/** Обработчики чатовой панели: панель эмитит намерения, логика остаётся в композаблах. */
export interface GameChatPanelActions {
  onSpeakerKeyChange: (key: string | null) => void;
  openEntity: (entityKey: string) => Promise<void>;
  retry: () => Promise<void>;
  clearProcessNotice: () => void;
  continueProcess: () => void;
}
