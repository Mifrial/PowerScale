import { createApp, defineAsyncComponent, watch } from 'vue';
import { createPinia } from 'pinia';
import App from '@/App.vue';
import router from '@/router';
import vuetify from '@/plugins/vuetify';
import './assets/global.css';

import { useAuthStore } from '@/modules/Core/Auth/Store/auth';
import { registerAuthApi, registerAuthModule } from '@/modules/Core/Auth/init';
import { registerUserApi, registerGroupApi } from '@/modules/Core/User/init';
import { registerKeywordApi, registerKeywordModule } from '@/modules/Roleplay/Keyword/init';
import { registerLoggerApi, registerLoggerModule } from '@/modules/Core/Logger/init';
import { registerFileApi, registerFileModule } from '@/modules/Core/File/init';
import { registerAssetApi } from '@/modules/Library/Asset/init';
import { registerBestiaryApi, registerBestiaryModule, registerBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import { registerMechanicApi, registerMechanicModule } from '@/modules/Roleplay/Mechanic/init';
import { registerTemplateApi } from '@/modules/Messages/Notifications/init';
import { registerRuleSpaceApi } from '@/modules/Roleplay/RuleSpace/init';
import { registerRuleApi } from '@/modules/Roleplay/Rule/init';
import { registerChatApi, registerChatModule } from '@/modules/Messages/Chat/init';
import { registerNotesApi, registerNotesModule } from '@/modules/Messages/Notes/init';
import { registerNotificationApi } from '@/modules/Messages/Notifications/init';
import { registerCsrfApi, getCsrfApi } from '@/modules/Core/Engine/init';
import {
  registerMacroApi,
  registerGameApi,
  registerGameModule,
  registerGameRealtimePort,
  registerGameSceneApi,
  registerGameMapApi,
} from '@/modules/Roleplay/Game/init';
import { gameBattleSheetsCache } from '@/modules/Roleplay/Game/Service/Instance/gameBattleSheetsCache';
import { registerProfileSection, registerUserModule } from '@/modules/Core/User/init';
import { registerMapApi, registerMapModule } from '@/modules/Roleplay/Map/init';
import { registerSceneApi, registerSceneModule, sceneStandeeCatalog } from '@/modules/Roleplay/Scene/init';
import { registerStandeeApi, registerStandeeModule, standeeSceneCatalog } from '@/modules/Roleplay/Standee/init';
import { registerLoreApi, registerLoreModule } from '@/modules/Roleplay/Lore/init';
import { registerRuleModule } from '@/modules/Roleplay/Rule/init';
import { registerRuleSpaceModule } from '@/modules/Roleplay/RuleSpace/init';
import { registerCharacterModule, registerCharacterApi } from '@/modules/Roleplay/Character/init';
import { registerNotificationModule } from '@/modules/Messages/Notifications/init';
import { registerHomeModule } from '@/modules/Roleplay/Home/init';
import { registerCardModule, registerCardRulesetsApi, registerCardRulesetsAdminApi } from '@/modules/Cards/Card/init';
import { registerCardSetModule, registerCardSetsApi } from '@/modules/Cards/CardSet/init';
import { registerCardDeckModule, registerCardDecksApi } from '@/modules/Cards/CardDeck/init';
import {
  registerCardTableModule,
  registerCardTableApi,
  registerCardTableRealtimePort,
} from '@/modules/Cards/CardTable/init';
import {
  registerCardGuidesApi,
  registerCardGuidesAdminApi,
  registerCardRulesModule,
} from '@/modules/Cards/CardRules/init';
import { assertMenuTree, registerPageThemeRoutes, registerThemeApi, themeManager } from '@/modules/Core/UI/init';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';

import { initBaseFieldTypes } from '@/modules/Core/UI/Service/Field/initBaseFieldTypes';

async function registerApiLayer(): Promise<void> {
  const isMock = import.meta.env.VITE_API_MODE !== 'real';

  if (isMock) {
    const { mockAuthApi } = await import('@/modules/Core/Auth/Mock/mockAuthApi');
    const { mockChatApi } = await import('@/modules/Messages/Chat/Mock/mockChatApi');
    const { mockNoteApi } = await import('@/modules/Messages/Notes/Mock/mockNoteApi');
    const { mockNotificationApi } = await import('@/modules/Messages/Notifications/Mock/mockNotificationApi');
    const { mockCsrfApi } = await import('@/modules/Core/Engine/Mock/mockCsrfApi');
    const { mockThemeApi } = await import('@/modules/Core/UI/Mock/mockThemeApi');
    const { mockUserApi } = await import('@/modules/Core/User/Mock/mockUserApi');
    const { mockGroupApi } = await import('@/modules/Core/User/Mock/mockGroupApi');
    const { mockKeywordApi } = await import('@/modules/Roleplay/Keyword/Mock/mockKeywordApi');
    const { mockLoggerApi } = await import('@/modules/Core/Logger/Mock/mockLoggerApi');
    const { mockFileApi } = await import('@/modules/Core/File/Mock/mockFileApi');
    const { mockAssetApi } = await import('@/modules/Library/Asset/Mock/mockAssetApi');
    const { mockBestiaryApi } = await import('@/modules/Roleplay/Bestiary/Mock/mockBestiaryApi');
    const { mockBestiaryPackApi } = await import('@/modules/Roleplay/Bestiary/Mock/mockBestiaryPackApi');
    const { mockMechanicApi } = await import('@/modules/Roleplay/Mechanic/Mock/mockMechanicApi');
    const { mockTemplateApi } = await import('@/modules/Messages/Notifications/Mock/mockTemplateApi');
    const { mockRuleSpaceApi } = await import('@/modules/Roleplay/RuleSpace/Mock/mockRuleSpaceApi');
    const { mockRuleApi } = await import('@/modules/Roleplay/Rule/Mock/mockRuleApi');
    const { mockMacroApi } = await import('@/modules/Roleplay/Game/Mock/mockMacroApi');
    const { mockGameApi } = await import('@/modules/Roleplay/Game/Mock/mockGameApi');
    const { mockGameRealtimePort } = await import('@/modules/Roleplay/Game/Mock/mockGameRealtimePort');
    const { mockGameSceneApi } = await import('@/modules/Roleplay/Game/Mock/mockGameSceneApi');
    const { mockGameMapApi } = await import('@/modules/Roleplay/Game/Mock/mockGameMapApi');
    const { mockCharacterApi } = await import('@/modules/Roleplay/Character/Mock/mockCharacterApi');
    const { mockMapApi } = await import('@/modules/Roleplay/Map/Mock/mockMapApi');
    const { mockSceneApi } = await import('@/modules/Roleplay/Scene/Mock/mockSceneApi');
    const { mockStandeeApi } = await import('@/modules/Roleplay/Standee/Mock/mockStandeeApi');
    const { mockLoreApi } = await import('@/modules/Roleplay/Lore/Mock/mockLoreApi');
    const { mockCardRulesetsApi } = await import('@/modules/Cards/Card/Mock/mockCardRulesetsApi');
    const { mockCardRulesetsAdminApi } = await import('@/modules/Cards/Card/Mock/mockCardRulesetsAdminApi');
    const { mockCardGuidesApi } = await import('@/modules/Cards/CardRules/Mock/mockCardGuidesApi');
    const { mockCardGuidesAdminApi } = await import('@/modules/Cards/CardRules/Mock/mockCardGuidesAdminApi');
    const { mockCardSetApi } = await import('@/modules/Cards/CardSet/Mock/mockCardSetApi');
    const { mockCardDeckApi } = await import('@/modules/Cards/CardDeck/Mock/mockCardDeckApi');
    const { mockCardTableApi } = await import('@/modules/Cards/CardTable/Mock/mockCardTableApi');
    const { mockCardTableRealtime } = await import('@/modules/Cards/CardTable/Mock/mockCardTableRealtime');

    registerAuthApi(mockAuthApi);
    registerChatApi(mockChatApi);
    registerNotesApi(mockNoteApi);
    registerNotificationApi(mockNotificationApi);
    registerUserApi(mockUserApi);
    registerGroupApi(mockGroupApi);
    registerKeywordApi(mockKeywordApi);
    registerLoggerApi(mockLoggerApi);
    registerFileApi(mockFileApi);
    registerAssetApi(mockAssetApi);
    registerBestiaryApi(mockBestiaryApi);
    registerBestiaryPackApi(mockBestiaryPackApi);
    registerMechanicApi(mockMechanicApi);
    registerTemplateApi(mockTemplateApi);
    registerRuleSpaceApi(mockRuleSpaceApi);
    registerRuleApi(mockRuleApi);
    registerMacroApi(mockMacroApi);
    registerGameApi(mockGameApi);
    registerGameRealtimePort(mockGameRealtimePort);
    registerGameSceneApi(mockGameSceneApi);
    registerGameMapApi(mockGameMapApi);
    registerCharacterApi(mockCharacterApi);
    registerMapApi(mockMapApi);
    registerSceneApi(mockSceneApi);
    registerStandeeApi(mockStandeeApi);
    registerLoreApi(mockLoreApi);
    registerCardRulesetsApi(mockCardRulesetsApi);
    registerCardRulesetsAdminApi(mockCardRulesetsAdminApi);
    registerCardGuidesApi(mockCardGuidesApi);
    registerCardGuidesAdminApi(mockCardGuidesAdminApi);
    registerCardSetsApi(mockCardSetApi);
    registerCardDecksApi(mockCardDeckApi);
    registerCardTableApi(mockCardTableApi);
    registerCardTableRealtimePort(mockCardTableRealtime);
    registerCsrfApi(mockCsrfApi);
    registerThemeApi(mockThemeApi);
  } else {
    const { HttpClient, Engine, registerEngine } = await import('@/modules/Core/Engine/init');
    const { AuthApi } = await import('@/modules/Core/Auth/Service/AuthApi');
    const { ChatApi } = await import('@/modules/Messages/Chat/Service/ChatApi');
    const { NoteApi } = await import('@/modules/Messages/Notes/Service/NoteApi');
    const { NotificationApi } = await import('@/modules/Messages/Notifications/Service/NotificationApi');
    const { CsrfApi } = await import('@/modules/Core/Engine/Service/CsrfApi');
    const { ThemeApi } = await import('@/modules/Core/UI/Service/Theme/ThemeApi');
    const { UserApi } = await import('@/modules/Core/User/Service/UserApi');
    const { GroupApi } = await import('@/modules/Core/User/Service/GroupApi');
    const { KeywordApi } = await import('@/modules/Roleplay/Keyword/Service/KeywordApi');
    const { LoggerApi } = await import('@/modules/Core/Logger/Service/LoggerApi');
    const { FileApi } = await import('@/modules/Core/File/Service/FileApi');
    const { AssetApi } = await import('@/modules/Library/Asset/Service/AssetApi');
    const { BestiaryApi } = await import('@/modules/Roleplay/Bestiary/Service/BestiaryApi');
    const { BestiaryPackApi } = await import('@/modules/Roleplay/Bestiary/Service/BestiaryPackApi');
    const { MechanicApi } = await import('@/modules/Roleplay/Mechanic/Service/MechanicApi');
    const { NotificationTemplateApi } =
      await import('@/modules/Messages/Notifications/Service/NotificationTemplateApi');
    const { RuleSpaceApi } = await import('@/modules/Roleplay/RuleSpace/Service/RuleSpaceApi');
    const { RuleApi } = await import('@/modules/Roleplay/Rule/Service/RuleApi');
    const { MacroApi } = await import('@/modules/Roleplay/Game/Service/MacroApi');
    const { GameApi } = await import('@/modules/Roleplay/Game/Service/GameApi');
    const { GameRealtimeApi } = await import('@/modules/Roleplay/Game/Service/GameRealtimeApi');
    const { CharacterApi } = await import('@/modules/Roleplay/Character/Service/CharacterApi');
    const { MapApi } = await import('@/modules/Roleplay/Map/Service/MapApi');
    const { SceneApi } = await import('@/modules/Roleplay/Scene/Service/SceneApi');
    const { StandeeApi } = await import('@/modules/Roleplay/Standee/Service/StandeeApi');
    const { GameSceneApi } = await import('@/modules/Roleplay/Game/Service/GameSceneApi');
    const { GameMapApi } = await import('@/modules/Roleplay/Game/Service/GameMapApi');
    const { LoreApi } = await import('@/modules/Roleplay/Lore/Service/LoreApi');
    const { CardRulesetsApi } = await import('@/modules/Cards/Card/Service/CardRulesetsApi');
    const { CardRulesetsAdminApi } = await import('@/modules/Cards/Card/Service/CardRulesetsAdminApi');
    const { CardGuidesApi } = await import('@/modules/Cards/CardRules/Service/CardGuidesApi');
    const { CardGuidesAdminApi } = await import('@/modules/Cards/CardRules/Service/CardGuidesAdminApi');
    const { CardSetApi } = await import('@/modules/Cards/CardSet/Service/CardSetApi');
    const { CardDeckApi } = await import('@/modules/Cards/CardDeck/Service/CardDeckApi');
    const { CardTableApi } = await import('@/modules/Cards/CardTable/Service/CardTableApi');
    const { CardTableRealtimeApi } = await import('@/modules/Cards/CardTable/Service/CardTableRealtimeApi');

    const csrfApi = new CsrfApi();
    registerCsrfApi(csrfApi);

    const getCsrfToken = () => getCsrfApi().getToken();
    const http = new HttpClient({ baseUrl: import.meta.env.VITE_API_BASE_URL || '/api', getCsrfToken });
    const engine = new Engine(http);
    registerEngine(engine);
    registerAuthApi(new AuthApi(engine));
    registerChatApi(new ChatApi(engine));
    registerNotesApi(new NoteApi(engine));
    registerNotificationApi(new NotificationApi(engine));
    registerUserApi(new UserApi(engine));
    registerGroupApi(new GroupApi(engine));
    registerKeywordApi(new KeywordApi(engine));
    registerLoggerApi(new LoggerApi(engine));
    registerFileApi(new FileApi(engine));
    registerAssetApi(new AssetApi(engine));
    registerBestiaryApi(new BestiaryApi(engine));
    registerBestiaryPackApi(new BestiaryPackApi(engine));
    registerMechanicApi(new MechanicApi(engine));
    registerTemplateApi(new NotificationTemplateApi(engine));
    registerRuleSpaceApi(new RuleSpaceApi(engine));
    registerRuleApi(new RuleApi(engine));
    registerMacroApi(new MacroApi(engine));
    registerGameApi(new GameApi(engine, gameBattleSheetsCache));
    registerGameRealtimePort(new GameRealtimeApi(engine));
    registerGameSceneApi(new GameSceneApi(engine));
    registerGameMapApi(new GameMapApi(engine));
    registerCharacterApi(new CharacterApi(engine));
    registerMapApi(new MapApi(engine));
    registerSceneApi(new SceneApi(engine));
    registerStandeeApi(new StandeeApi(engine));
    registerLoreApi(new LoreApi(engine));
    registerCardRulesetsApi(new CardRulesetsApi(engine));
    registerCardRulesetsAdminApi(new CardRulesetsAdminApi(engine));
    registerCardGuidesApi(new CardGuidesApi(engine));
    registerCardGuidesAdminApi(new CardGuidesAdminApi(engine));
    registerCardSetsApi(new CardSetApi(engine));
    registerCardDecksApi(new CardDeckApi(engine));
    registerCardTableApi(new CardTableApi(engine));
    registerCardTableRealtimePort(new CardTableRealtimeApi(engine));
    registerThemeApi(new ThemeApi(engine));
  }
}

async function bootstrap(): Promise<void> {
  await registerApiLayer();

  getCsrfApi().initToken();

  const app = createApp(App);
  app.use(createPinia());

  registerUserModule();
  const ThemeProfileSection = defineAsyncComponent(
    () => import('@/modules/Core/UI/Component/Theme/ThemeProfileSection.vue'),
  );
  registerProfileSection({ id: 'theme', component: ThemeProfileSection });
  registerAuthModule();
  registerHomeModule();
  registerChatModule();
  registerNotesModule();
  registerKeywordModule();
  registerLoggerModule();
  registerFileModule();
  registerMechanicModule();
  await registerRuleModule();
  registerRuleSpaceModule();
  registerGameModule();
  registerMapModule();
  registerSceneModule();
  sceneStandeeCatalog.register(standeeSceneCatalog);
  registerStandeeModule();
  registerLoreModule();
  registerBestiaryModule();
  registerCharacterModule();
  registerNotificationModule();
  registerCardModule();
  registerCardSetModule();
  registerCardDeckModule();
  registerCardTableModule();
  registerCardRulesModule();
  assertMenuTree();

  initBaseFieldTypes();

  app.use(vuetify);
  themeManager.applyInitial(vuetify.theme);
  registerPageThemeRoutes(router.getRoutes());

  const auth = useAuthStore();
  const themeStore = useThemeStore();

  function currentRouteName(): string | undefined {
    const name = router.currentRoute.value.name;

    return typeof name === 'string' ? name : undefined;
  }

  // pageState передаётся только после загрузки аккаунта: до неё резолвер читает кэш.
  function applyRouteTheme(routeName?: string): void {
    const pageState = themeStore.isAccountLoaded
      ? { pageThemes: themeStore.pageThemes, defaultThemeRef: themeStore.defaultThemeRef }
      : undefined;
    themeManager.applyForRoute(vuetify.theme, routeName, pageState);
  }

  router.afterEach((to) => applyRouteTheme(typeof to.name === 'string' ? to.name : undefined));
  if (import.meta.env.DEV) {
    window.__appTheme = {
      list: () => themeManager.listThemes().map((theme) => theme.ref),
      get: () => vuetify.theme.name.value,
      set: (ref) => themeManager.selectTheme(vuetify.theme, ref),
    };
  }
  app.use(router);

  async function syncThemeWithAccount(): Promise<void> {
    try {
      if (auth.userId !== null) {
        const loaded = await themeStore.loadAccount(auth.userId);
        if (loaded) {
          applyRouteTheme(currentRouteName());
        }

        return;
      }
      themeStore.clearAccount();
      themeManager.applyInitial(vuetify.theme);
      applyRouteTheme(currentRouteName());
    } catch (error) {
      console.error('Не удалось синхронизировать тему с аккаунтом', error);
    }
  }

  void router.isReady().then(() => {
    void syncThemeWithAccount();
  });
  watch(
    () => [auth.userId, auth.isGuest] as const,
    () => {
      void syncThemeWithAccount();
    },
  );

  app.mount('#app');
}

bootstrap();
