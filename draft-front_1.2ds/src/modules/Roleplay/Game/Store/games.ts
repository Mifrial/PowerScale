import { defineStore } from 'pinia';
import { ref } from 'vue';
import type { Game } from '@/modules/Roleplay/Game/Dto/Game';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameMember } from '@/modules/Roleplay/Game/Dto/GameMember';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import { getGameApi } from '@/modules/Roleplay/Game/init';

/** Сравнивает JSON-совместимые значения по содержимому: карточка игры приходит целиком. */
function isSameJsonValue(left: unknown, right: unknown): boolean {
  return JSON.stringify(left) === JSON.stringify(right);
}

export const useGameStore = defineStore('games', () => {
  const games = ref<Game[]>([]);
  const currentGame = ref<GameDetail | null>(null);
  // Имя открытого НПС для хлебных крошек: страница кладёт после загрузки, резолвер читает реактивно.
  const currentNpc = ref<GameNpc | null>(null);
  const loading = ref(false);
  const error = ref<string | null>(null);
  const detailLoading = ref(false);
  const detailError = ref<string | null>(null);

  async function fetchGames(signal?: AbortSignal) {
    loading.value = true;
    error.value = null;
    try {
      games.value = await getGameApi().getGames(signal);
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') return;
      error.value = 'Не удалось загрузить игры';
    } finally {
      loading.value = false;
    }
  }

  async function fetchGame(id: number, signal?: AbortSignal): Promise<GameDetail | null> {
    detailLoading.value = true;
    detailError.value = null;
    try {
      const detail = await getGameApi().getGame(id, signal);
      // Снимок, а не живая ссылка: мок-«бэк» мутирует общий массив gameDetails, и присвоение
      // уже записанного им объекта в members (store.updateMember) не триггерило бы реактивность
      // (hasChanged = false при той же ссылке) — UI не перерисовывался. Настоящий API отдаёт JSON-копию.
      const snapshot = structuredClone(detail);
      currentGame.value = snapshot;

      return snapshot;
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') return null;
      detailError.value = 'Не удалось загрузить игру';

      return null;
    } finally {
      detailLoading.value = false;
    }
  }

  function clearCurrent() {
    currentGame.value = null;
    currentNpc.value = null;
  }

  function setCurrentNpc(npc: GameNpc | null): void {
    currentNpc.value = npc;
  }

  // Управление участниками: мутируем открытую карточку локально (роль/права/состав),
  // чтобы не перезагружать деталь (сброс вкладок) на каждое действие.
  function updateMember(member: GameMember) {
    if (!currentGame.value) return;
    const idx = currentGame.value.members.findIndex((m) => m.userId === member.userId);
    if (idx !== -1) currentGame.value.members[idx] = member;
  }

  function addMember(member: GameMember) {
    if (!currentGame.value) return;
    if (currentGame.value.members.some((m) => m.userId === member.userId)) return;
    currentGame.value.members.push(member);
    currentGame.value.game.memberCount = currentGame.value.members.length;
  }

  function removeMember(userId: number) {
    if (!currentGame.value) return;
    currentGame.value.members = currentGame.value.members.filter((m) => m.userId !== userId);
    currentGame.value.game.memberCount = currentGame.value.members.length;
  }

  // Локальная мутация открытой карточки после updateGame из вкладки «Чат игры»
  // (снимок, как fetchGame — стор независим от мок-бэка, D25).
  //
  // Обновляем только изменившиеся поля: после каста карточка обычно приходит
  // байт-в-байт, а замена объекта целиком инвалидирует `props.detail.game` и
  // запускает пересборку всех боевых моделей участников.
  function applyGameUpdate(detail: GameDetail) {
    const current = currentGame.value;
    const next = structuredClone(detail);
    if (current === null) {
      currentGame.value = next;

      return;
    }
    if (isSameJsonValue(current, next)) return;

    const isGameChanged = !isSameJsonValue(current.game, next.game);
    const isSpaceChanged =
      isGameChanged &&
      (current.game.spaceId !== next.game.spaceId || current.game.rulesRevision !== next.game.rulesRevision);

    if (isGameChanged) current.game = next.game;
    if (current.description !== next.description) current.description = next.description;
    if (current.osPointsLimit !== next.osPointsLimit) current.osPointsLimit = next.osPointsLimit;
    if (current.olPointsLimit !== next.olPointsLimit) current.olPointsLimit = next.olPointsLimit;
    if (current.orPointsLimit !== next.orPointsLimit) current.orPointsLimit = next.orPointsLimit;
    if (current.moneyLimit !== next.moneyLimit) current.moneyLimit = next.moneyLimit;
    if (!isSameJsonValue(current.forbiddenTags, next.forbiddenTags)) current.forbiddenTags = next.forbiddenTags;
    if (!isSameJsonValue(current.members, next.members)) current.members = next.members;
    if (current.discussionChatId !== next.discussionChatId) current.discussionChatId = next.discussionChatId;
    if (current.gameChatId !== next.gameChatId) current.gameChatId = next.gameChatId;

    // Смена мира/ревизии перезагружает зависимые данные по идентичности detail
    // (например, имя пространства в GameDetailPage). Обычные правки карточки
    // реактивны и без замены корневого объекта.
    if (isSpaceChanged) currentGame.value = { ...current };
  }

  return {
    games,
    currentGame,
    currentNpc,
    loading,
    error,
    detailLoading,
    detailError,
    fetchGames,
    fetchGame,
    clearCurrent,
    setCurrentNpc,
    updateMember,
    addMember,
    removeMember,
    applyGameUpdate,
  };
});
