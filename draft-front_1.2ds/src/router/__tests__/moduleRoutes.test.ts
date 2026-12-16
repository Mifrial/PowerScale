import { describe, it, expect } from 'vitest';
import type { RouteRecordRaw } from 'vue-router';
import { moduleChildren } from '@/router/moduleRoutes';
import { cardsRoutes, cardsAdminChildren, cardsSessionRoutes } from '@/modules/Cards/routes';

const meta = (r: RouteRecordRaw) => r.meta;

const collectRouteKeys = (records: RouteRecordRaw[], level: string, names: Set<string>, paths: Set<string>) => {
  for (const record of records) {
    if (record.name) {
      const name = String(record.name);
      expect(names.has(name), `duplicate name ${name} at ${level}`).toBe(false);
      names.add(name);
    }
    const path = `${level}/${record.path}`;
    expect(paths.has(path), `duplicate path ${path}`).toBe(false);
    paths.add(path);
    if (record.children) collectRouteKeys(record.children, path, names, paths);
  }
};

describe('moduleRoutes: единая 404/403', () => {
  it('содержит канонический /404 (NotFound) с guestAllowed', () => {
    const route = moduleChildren.find((r) => r.name === 'NotFound');
    expect(route?.path).toBe('/404');
    expect(meta(route as RouteRecordRaw)?.guestAllowed).toBe(true);
  });

  it('содержит catch-all /:pathMatch(.*)* с guestAllowed и редиректом на /404', () => {
    const route = moduleChildren.find((r) => r.name === 'NotFoundCatchAll');
    expect(route?.path).toBe('/:pathMatch(.*)*');
    expect(meta(route as RouteRecordRaw)?.guestAllowed).toBe(true);
    expect(route?.redirect).toBe('/404');
  });

  it('маршруты Cards: публичные наборы/карты, новый маршрут с требует ключ, админка manifest', () => {
    expect(Array.isArray(cardsRoutes)).toBe(true);
    expect(Array.isArray(cardsAdminChildren)).toBe(true);
    const names = new Set<string>();
    const paths = new Set<string>();
    expect(() => collectRouteKeys(moduleChildren, '', names, paths)).not.toThrow();

    const byName = new Map(cardsRoutes.map((route) => [String(route.name), route]));
    expect(byName.get('CardTables')?.path).toBe('cards/tables');
    expect(byName.get('CardTables')?.meta?.guestAllowed).toBeUndefined();
    expect(typeof byName.get('CardTables')?.meta?.crumb).toBe('function');
    const sessionByName = new Map(cardsSessionRoutes.map((route) => [String(route.name), route]));
    expect(sessionByName.get('CardTable')?.path).toBe('/cards/tables/:tableId');
    expect(sessionByName.get('CardTable')?.meta?.guestAllowed).toBeUndefined();
    expect(sessionByName.get('CardTable')?.meta?.title).toBe('Стол');
    expect(byName.get('CardDecks')?.path).toBe('cards/decks');
    expect(byName.get('CardDecks')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardDecks')?.meta?.crumb).toBe('function');
    expect(byName.get('CardDeck')?.path).toBe('cards/decks/:deckId');
    expect(byName.get('CardDeck')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardDeck')?.meta?.crumb).toBe('function');
    expect(byName.get('CardSets')?.path).toBe('cards/sets');
    expect(byName.get('CardSets')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardSets')?.meta?.crumb).toBe('function');
    expect(byName.get('CardSet')?.path).toBe('cards/sets/:setId');
    expect(byName.get('CardSet')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardSet')?.meta?.crumb).toBe('function');
    expect(byName.get('CardDefinitionNew')?.meta?.requiresAny).toEqual(['cardSet.create']);
    expect(byName.get('CardDefinitionNew')?.meta?.guestAllowed).toBeUndefined();
    expect(byName.get('CardDefinition')?.meta?.guestAllowed).toBe(true);
    expect(typeof byName.get('CardDefinition')?.meta?.crumb).toBe('function');
    expect(byName.get('CardRules')?.path).toBe('cards/rules');
    expect(byName.get('CardRules')?.meta?.guestAllowed).toBe(true);
    expect(byName.get('CardRules')?.meta?.title).toBe('Правила игр');
    expect(typeof byName.get('CardRules')?.meta?.crumb).toBe('function');

    const adminRoot = cardsAdminChildren[0];
    expect(adminRoot?.path).toBe('card-rulesets');
    expect(typeof adminRoot?.meta?.crumb).toBe('function');
    expect(adminRoot?.meta?.requiresAny).toEqual(['cardRuleset.manage']);
    const adminNames = (adminRoot?.children ?? []).map((route) => String(route.name));
    expect(adminNames).toEqual(['CardRulesets', 'CardRulesetNew', 'CardRulesetEdit']);
    for (const child of adminRoot?.children ?? []) {
      expect(typeof child.meta?.crumb === 'function' || child.path === '').toBe(true);
    }
    const guideAdminRoot = cardsAdminChildren[1];
    expect(guideAdminRoot?.path).toBe('card-guide');
    expect(guideAdminRoot?.meta?.requiresAny).toEqual(['cardRules.manage']);
    expect(typeof guideAdminRoot?.meta?.crumb).toBe('function');
    expect((guideAdminRoot?.children ?? []).map((route) => String(route.name))).toEqual(['CardGuideAdmin']);
    expect(guideAdminRoot?.children?.[0]?.path).toBe('');
  });
});
