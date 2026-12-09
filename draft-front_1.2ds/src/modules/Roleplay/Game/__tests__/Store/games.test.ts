import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { watchEffect } from 'vue';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import { registerGameApi } from '@/modules/Roleplay/Game/init';
import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';

/** Снимок detail без proxy-обёрток Pinia. */
function plainClone(detail: GameDetail): GameDetail {
  return JSON.parse(JSON.stringify(detail)) as GameDetail;
}

describe('games store: мутация участников', () => {
  it('updateMember реактивно виден (регрессия алиасинга с мок-бэком)', async () => {
    setActivePinia(createPinia());
    registerGameApi(mockGameApi);
    const store = useGameStore();
    await store.fetchGame(1);

    const idx = store.currentGame!.members.findIndex((m) => m.userId === 4);
    let seenRole: string | null = null;
    const stop = watchEffect(() => {
      seenRole = store.currentGame?.members[idx]?.role ?? null;
    });

    // Мок мутирует общий gameDetails; стор должен держать снимок, иначе присвоение того же
    // объекта не триггерит реактивность (hasChanged false) и подписчики не обновятся.
    const updated = await mockGameApi.updateGameMember(1, 4, { role: 'gm', permissions: ['game.moderate'] });
    store.updateMember(updated);
    await Promise.resolve();

    expect(store.currentGame?.members[idx]?.role).toBe('gm');
    expect(store.currentGame?.members[idx]?.permissions).toContain('game.moderate');
    expect(seenRole).toBe('gm');
    stop();
  });
});

describe('games store: точечный applyGameUpdate', () => {
  it('неизменённая карточка не заменяет ссылки', async () => {
    setActivePinia(createPinia());
    registerGameApi(mockGameApi);
    const store = useGameStore();
    await store.fetchGame(1);

    const before = store.currentGame!;
    const beforeGame = before.game;
    const beforeMembers = before.members;

    store.applyGameUpdate(plainClone(before));

    expect(store.currentGame).toBe(before);
    expect(store.currentGame!.game).toBe(beforeGame);
    expect(store.currentGame!.members).toBe(beforeMembers);
  });

  it('меняет только участников, сохраняя карточку игры', async () => {
    setActivePinia(createPinia());
    registerGameApi(mockGameApi);
    const store = useGameStore();
    await store.fetchGame(1);

    const before = store.currentGame!;
    const beforeGame = before.game;
    const beforeMembers = before.members;
    const next = plainClone(before);
    next.members[0]!.permissions = [...next.members[0]!.permissions, 'test.onlyOnce'];

    store.applyGameUpdate(next);

    expect(store.currentGame).toBe(before);
    expect(store.currentGame!.game).toBe(beforeGame);
    expect(store.currentGame!.members).not.toBe(beforeMembers);
    expect(store.currentGame!.members[0]!.permissions).toContain('test.onlyOnce');
  });

  it('смена мира меняет идентичность detail для вотчеров страницы', async () => {
    setActivePinia(createPinia());
    registerGameApi(mockGameApi);
    const store = useGameStore();
    await store.fetchGame(1);

    const before = store.currentGame!;
    const targetSpaceId = before.game.spaceId + 1;
    const next = plainClone(before);
    next.game.spaceId = targetSpaceId;

    store.applyGameUpdate(next);

    expect(store.currentGame).not.toBe(before);
    expect(store.currentGame!.game.spaceId).toBe(targetSpaceId);
  });
});
