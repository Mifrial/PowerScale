import { describe, it, expect, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { resetPermissionRegistries } from '@/modules/Core/User/init';
import { assertMenuTree, getMenuTree, resetMenuRegistry } from '@/modules/Core/UI/init';
import { registerCardModule } from '@/modules/Cards/Card/init';
import { registerCardSetModule, CardPreview, getManifestLookupService } from '@/modules/Cards/CardSet/init';
import { registerCardDeckModule, getCardDeckTitle, setCardDeckTitle } from '@/modules/Cards/CardDeck/init';
import { moduleChildren } from '@/router/moduleRoutes';

beforeEach(() => {
  resetMenuRegistry();
  resetPermissionRegistries();
  setActivePinia(createPinia());
});

describe('CardDeck модуль: меню, маршруты и крошки', () => {
  it('пункт cardDecks появляется только после registerCardDeckModule и идёт перед cardSets', () => {
    registerCardModule();
    expect(getMenuTree().some((node) => node.id === 'cards')).toBe(false);
    registerCardSetModule();
    let section = getMenuTree().find((node) => node.id === 'cards');
    expect(section?.kind).toBe('menuSection');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardSets']);
    }
    registerCardDeckModule();
    section = getMenuTree().find((node) => node.id === 'cards');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardDecks', 'cardSets']);
      const item = section.children.find((node) => node.id === 'cardDecks');
      expect(item?.kind).toBe('menuItem');
      if (item?.kind === 'menuItem') {
        expect(item.to).toBe('/cards/decks');
        expect(item.order).toBe(20);
        expect(item.icon).toBe('mdi-cards-outline');
      }
    }
    expect(() => assertMenuTree()).not.toThrow();
  });

  it('маршруты cards/decks и cards/decks/:deckId публичны и имеют crumb-функции', () => {
    const byName = new Map(moduleChildren.map((route) => [String(route.name), route]));
    expect(byName.get('CardDecks')?.path).toBe('cards/decks');
    expect(byName.get('CardDecks')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardDecks')?.meta?.crumb).toBe('function');
    expect(byName.get('CardDeck')?.path).toBe('cards/decks/:deckId');
    expect(byName.get('CardDeck')?.meta?.guestAllowed).toBe(true);
    const crumb = byName.get('CardDeck')?.meta?.crumb;
    expect(typeof crumb).toBe('function');
    if (typeof crumb === 'function') {
      expect(crumb({ params: { deckId: '1' } } as unknown as RouteLocationNormalizedLoaded)).toEqual([
        { title: 'Колоды', to: '/cards/decks' },
        { title: 'Колода' },
      ]);
      setCardDeckTitle(5, 'Моя колода');
      expect(getCardDeckTitle(5)).toBe('Моя колода');
      expect(crumb({ params: { deckId: '5' } } as unknown as RouteLocationNormalizedLoaded)).toEqual([
        { title: 'Колоды', to: '/cards/decks' },
        { title: 'Моя колода' },
      ]);
    }
  });

  it('публичные фасады CardSet экспортируют CardPreview и getManifestLookupService().getRecord', () => {
    expect(CardPreview).toBeDefined();
    const lookup = getManifestLookupService();
    expect(typeof lookup.getRecord).toBe('function');
  });
});
