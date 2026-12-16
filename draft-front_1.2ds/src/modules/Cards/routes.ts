import type { RouteLocationNormalizedLoaded, RouteRecordRaw } from 'vue-router';
import type { BreadcrumbItem } from '@/router/BreadcrumbItem';
import { getCardSetTitle } from '@/modules/Cards/CardSet/init';
import { CardSetsPage, CardSetPage, CardDefinitionPage } from '@/modules/Cards/CardSet/init';
import { CardRulesetsPage, CardRulesetEditorPage } from '@/modules/Cards/Card/init';
import { CardDecksPage, CardDeckPage, getCardDeckTitle } from '@/modules/Cards/CardDeck/init';
import { CardTablesPage, CardTablePage, getCardTableTitle } from '@/modules/Cards/CardTable/init';
import { CardGuidePage, CardGuideAdminPage } from '@/modules/Cards/CardRules/init';

function setCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const setId = String(to.params.setId ?? '');
  const title = getCardSetTitle(setId) ?? 'Набор';

  return [{ title: 'Наборы карт', to: '/cards/sets' }, { title }];
}

function cardCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const crumbs = setCrumb(to);
  if (to.params.definitionId === undefined) {
    crumbs.push({ title: 'Новая карта' });
  } else if (to.name === 'CardDefinition') {
    crumbs.push({ title: 'Карта' });
  }

  return crumbs;
}

function deckCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const deckId = String(to.params.deckId ?? '');
  const title = getCardDeckTitle(deckId) ?? 'Колода';

  return [{ title: 'Колоды', to: '/cards/decks' }, { title }];
}

function tableCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const tableId = String(to.params.tableId ?? '');
  const title = getCardTableTitle(tableId) ?? 'Стол';

  return [{ title: 'Столы', to: '/cards/tables' }, { title }];
}

function rulesetsCrumb(): BreadcrumbItem[] {
  return [{ title: 'Системы правил карт', to: '/admin/card-rulesets' }];
}

function rulesetEditorCrumb(): BreadcrumbItem[] {
  return [...rulesetsCrumb(), { title: 'Редактор' }];
}

export const cardsRoutes: RouteRecordRaw[] = [
  {
    path: 'cards/tables',
    name: 'CardTables',
    component: CardTablesPage,
    meta: {
      title: 'Столы',
      crumb: () => [{ title: 'Столы', to: '/cards/tables' }],
    },
  },
  {
    path: 'cards/decks',
    name: 'CardDecks',
    component: CardDecksPage,
    meta: {
      title: 'Колоды',
      guestAllowed: true,
      crumb: () => [{ title: 'Колоды', to: '/cards/decks' }],
    },
  },
  {
    path: 'cards/decks/:deckId',
    name: 'CardDeck',
    props: true,
    component: CardDeckPage,
    meta: {
      title: 'Колода',
      guestAllowed: true,
      crumb: deckCrumb,
    },
  },
  {
    path: 'cards/sets',
    name: 'CardSets',
    component: CardSetsPage,
    meta: {
      title: 'Наборы карт',
      guestAllowed: true,
      crumb: () => [{ title: 'Наборы карт', to: '/cards/sets' }],
    },
  },
  {
    path: 'cards/sets/:setId',
    name: 'CardSet',
    props: true,
    component: CardSetPage,
    meta: {
      title: 'Набор карт',
      guestAllowed: true,
      crumb: setCrumb,
    },
  },
  {
    path: 'cards/sets/:setId/cards/new',
    name: 'CardDefinitionNew',
    props: true,
    component: CardDefinitionPage,
    meta: {
      title: 'Новая карта',
      requiresAny: ['cardSet.create'],
      crumb: cardCrumb,
    },
  },
  {
    path: 'cards/sets/:setId/cards/:definitionId',
    name: 'CardDefinition',
    props: true,
    component: CardDefinitionPage,
    meta: {
      title: 'Карта',
      guestAllowed: true,
      crumb: cardCrumb,
    },
  },
  {
    path: 'cards/rules',
    name: 'CardRules',
    component: CardGuidePage,
    meta: {
      title: 'Правила игр',
      guestAllowed: true,
      crumb: () => [{ title: 'Правила игр', to: '/cards/rules' }],
    },
  },
];

/** Полноэкранный shell карточного стола живёт вне AppShell. */
export const cardsSessionRoutes: RouteRecordRaw[] = [
  {
    path: '/cards/tables/:tableId',
    name: 'CardTable',
    props: true,
    component: CardTablePage,
    meta: { title: 'Стол', crumb: tableCrumb },
  },
];

export const cardsAdminChildren: RouteRecordRaw[] = [
  {
    path: 'card-rulesets',
    meta: { crumb: rulesetsCrumb, requiresAny: ['cardRuleset.manage'] },
    children: [
      {
        path: '',
        name: 'CardRulesets',
        component: CardRulesetsPage,
        meta: { title: 'Системы правил карт' },
      },
      {
        path: 'new',
        name: 'CardRulesetNew',
        component: CardRulesetEditorPage,
        meta: {
          title: 'Новая система правил',
          crumb: () => [{ title: 'Новая система правил' }],
          requiresAny: ['cardRuleset.manage'],
        },
      },
      {
        path: ':id/edit',
        name: 'CardRulesetEdit',
        component: CardRulesetEditorPage,
        meta: {
          title: 'Редактор системы правил',
          crumb: rulesetEditorCrumb,
          requiresAny: ['cardRuleset.manage'],
        },
      },
    ],
  },
  {
    path: 'card-guide',
    meta: {
      crumb: () => [{ title: 'Редактор правил игр', to: '/admin/card-guide' }],
      requiresAny: ['cardRules.manage'],
    },
    children: [
      {
        path: '',
        name: 'CardGuideAdmin',
        component: CardGuideAdminPage,
        meta: { title: 'Редактор правил игр' },
      },
    ],
  },
];
