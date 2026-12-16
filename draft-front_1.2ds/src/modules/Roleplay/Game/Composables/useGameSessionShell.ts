import { computed, onBeforeUnmount, onMounted, reactive, ref, watch, type Ref } from 'vue';
import { useRouter } from 'vue-router';
import { useCurrentUser } from '@/modules/Core/User/init';
import { useFullscreen } from '@/modules/Core/UI/Composables/useFullscreen';
import { getGameApi, getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { gameAccessService } from '@/modules/Roleplay/Game/Service/Instance/gameAccessService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import { characterOverviewService, movementContextService } from '@/modules/Roleplay/Character/init';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { useGameCombatPanel } from '@/modules/Roleplay/Game/Composables/useGameCombatPanel';
import { useGameChatPanel } from '@/modules/Roleplay/Game/Composables/useGameChatPanel';
import { useGameSessionCommands } from '@/modules/Roleplay/Game/Composables/useGameSessionCommands';
import { useGameSessionPanels } from '@/modules/Roleplay/Game/Composables/useGameSessionPanels';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import {
  DEAD_STATE_CODE,
  ELECTROCHARGE_STATE_CODE,
  UNCONSCIOUS_STATE_CODE,
} from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';
import { gameSceneActorMenuService } from '@/modules/Roleplay/Game/Service/Instance/gameSceneActorMenuService';
import type {
  GameSceneActorMenuCode,
  GameSceneActorMenuItem,
} from '@/modules/Roleplay/Game/Service/GameSceneActorMenuService';
import { checkLaunchService } from '@/modules/Roleplay/Rule/init';
import { GameTurnFocusGuard } from '@/modules/Roleplay/Game/Service/GameTurnFocusGuard';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { gameSceneErrorMessage } from '@/modules/Roleplay/Game/Service/GameSceneErrorMessages';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameActiveTurn } from '@/modules/Roleplay/Game/Dto/GameActiveTurn';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameSceneActorSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActorSummary';
import type { GameSceneBattleRosterBridge } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneBattleRosterBridge';
import type { GameSceneMovementBridge } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMovementBridge';
import type { GameScenePieceStatus } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePieceStatus';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameBattlegroundPolicy } from '@/modules/Roleplay/Game/Dto/Scene/GameBattlegroundPolicy';
import type { GameScenePolicyConflict } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePolicyConflict';
import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import type { GameSceneWorkspaceHandle } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Что умеет боевая панель снаружи: открыть бросок и менять состав боя. */
export interface GameCombatPanelHandle {
  openInitiative: (keys: CombatEntityKey[]) => void;
  /** Открыть проверку для новых участников идущего боя. */
  openJoinInitiative: (keys: CombatEntityKey[]) => void;
  addToBattle: (keys: CombatEntityKey[]) => Promise<boolean>;
  removeFromBattle: (key: CombatEntityKey) => Promise<boolean>;
  isBattleActive: () => boolean;
  /** Ключи идущей шкалы: их не предлагаем повторно. */
  activeScaleKeys: () => CombatEntityKey[];
  /** Истощение и увечья участника: для плашки хода. */
  combatMetrics: (key: CombatEntityKey) => { exhaustion: number | null; maim: number | null };
  /** Текущий ход шкалы: автофокус сцены при входе и перезагрузке. */
  activeTurn: () => GameActiveTurn | null;
  /** Завершить бой из рейла тем же сценарием, что кнопка в шкале. */
  endBattle: () => Promise<void>;
}

/** Открытое меню действий по фигуре: цель, действующее лицо и готовые пункты. */
interface GameSceneActorMenuState {
  summary: GameSceneActorSummary;
  actingKey: CombatEntityKey | null;
  items: GameSceneActorMenuItem[];
}

/** Класс на <html>: у полноэкранной оболочки не должно быть полосы прокрутки. */
const SESSION_ROOT_CLASS = 'game-session-active';

/**
 * Полноэкранная игровая сессия: боевая панель, чат, сцена, рейл команд и панели.
 * Логика загрузки сцен, предпросмотра и запуска живёт здесь, а не в SFC.
 */
export function useGameSessionShell(gameId: Ref<number>, detail: Ref<GameDetail>) {
  const router = useRouter();
  const { currentUser } = useCurrentUser();

  const canEdit = computed(() => gameAccessService.canEditGame(currentUser.value, detail.value));

  const combat = useGameCombatPanel(
    reactive({
      active: true,
      detail,
      canEdit,
      topbarTarget: null,
    }),
  );
  const chat = useGameChatPanel(
    reactive({
      active: true,
      detail,
      canEdit,
      combat: combat.bridge,
    }),
  );

  const panels = useGameSessionPanels(gameId);
  // Весь оверлей на весь экран: разворачиваем корень документа, чтобы диалоги
  // и меню на body оставались внутри полноэкранного слоя.
  const shellFullscreen = useFullscreen(() => document.documentElement);

  const scenes = ref<GameSceneSummary[]>([]);
  const sceneFolders = ref<GameSceneFolder[]>([]);
  const sceneId = ref<number | null>(null);
  const previewSceneId = ref<number | null>(null);
  const scenesLoading = ref(false);
  const scenesBusy = ref(false);
  const scenesError = ref<string | null>(null);
  const managerOpen = ref(false);
  /** Управление набором карт: отдельное окно рейла, как у сцен. */
  const mapManagerOpen = ref(false);
  /** Конфликты расстановки: показываем их списком, как в рабочей области сцены. */
  const policyConflicts = ref<GameScenePolicyConflict[]>([]);
  const policyDialogOpen = ref(false);
  const sceneWorkspace = ref<GameSceneWorkspaceHandle | null>(null);
  const combatPanel = ref<GameCombatPanelHandle | null>(null);
  /** Старт из управления: диалог откроется, когда сцена догрузится. */
  const pendingStart = ref(false);

  const selectedScene = computed(() => scenes.value.find((scene) => scene.id === sceneId.value) ?? null);
  /** Ключ ходящего: во время игры плашка показывает его имя вместо названия локации. */
  const turnKey = ref<CombatEntityKey | null>(null);
  const turnName = computed(() => {
    const key = turnKey.value;
    if (key === null) return '';
    const [kind, rawId] = key.split(':');
    const id = Number(rawId);
    if (!Number.isInteger(id)) return '';

    return combat.model.strikeActorName(kind, id);
  });
  /** Метки ходящего для плашки: пустые, пока бой не загрузил шкалу. */
  const turnMetrics = computed<{ exhaustion: number | null; maim: number | null }>(() => {
    const key = turnKey.value;
    if (key === null) return { exhaustion: null, maim: null };

    return combatPanel.value?.combatMetrics(key) ?? { exhaustion: null, maim: null };
  });

  /**
   * Текущий ход из шкалы.
   *
   * Панель появляется позже первого рендера, поэтому computed пересчитается,
   * когда template ref получит экземпляр.
   */
  const activeTurn = computed<GameActiveTurn | null>(() => combatPanel.value?.activeTurn() ?? null);

  const turnFocusGuard = new GameTurnFocusGuard();
  /** Последняя обработанная подпись фокуса: живёт в оболочке, сервис stateless. */
  let lastFocusSignature: string | null = null;
  /** Область сцены, которой принадлежит подпись: после remount фокус повторяется. */
  let focusedWorkspace: GameSceneWorkspaceHandle | null = null;

  /**
   * Автофокус хода: показать этаж, крышу и камеру на ходящем.
   *
   * Одна попытка на ход и сцену. До загрузки сцены подпись не запоминается:
   * фокус ждёт `loaded`. Ручной выбор фигуры подпись не меняет, поэтому камера
   * сама не возвращается к ходящему.
   */
  watch(
    [
      activeTurn,
      () => sceneWorkspace.value,
      () => sceneWorkspace.value?.sceneId ?? null,
      () => sceneWorkspace.value?.loaded === true,
    ],
    ([turn, workspace, workspaceSceneId, isLoaded]) => {
      // Область перемонтировали: прежняя подпись больше не действует.
      if (workspace !== focusedWorkspace) {
        focusedWorkspace = workspace;
        lastFocusSignature = null;
      }
      if (turn === null || workspace === null || !isLoaded) return;
      const signature = turnFocusGuard.focusSignature(turn, gameId.value, workspaceSceneId);
      if (!turnFocusGuard.isNew(lastFocusSignature, signature)) return;
      workspace.focusTurn(turn.key);
      // Подпись — после попытки и независимо от результата: неразмещённую
      // фигуру не догоняем на каждом обновлении списка.
      lastFocusSignature = signature;
    },
    { immediate: true },
  );
  const actorMenu = ref<GameSceneActorMenuState | null>(null);
  /** Защита от гонки: меню открывает последний клик, а не самый медленный запрос листа. */
  let actorMenuSequence = 0;
  const currentScene = computed(() => scenes.value.find((scene) => scene.isCurrent) ?? null);
  const previewActive = computed(
    () => previewSceneId.value !== null && previewSceneId.value !== currentScene.value?.id,
  );

  /**
   * Сцена, к которой привязывается новый бой: только текущая и готовая.
   *
   * Сервер переводит её в «Идёт» и создаёт фигуры участников сам, поэтому
   * отдельный перевод фазы после броска не нужен.
   */
  const combatSceneId = computed(() => {
    const scene = currentScene.value;
    if (scene === null || !scene.isEnabled) return null;
    if (scene.status !== 'preparing' && scene.status !== 'active') return null;

    return scene.id;
  });

  /** Бой связан со сценой: участники добавляются и снимаются одним действием. */
  const battleRoster = computed<GameSceneBattleRosterBridge>(() => ({
    isActive: () => combatPanel.value?.isBattleActive() === true,
    add: async (keys) => (await combatPanel.value?.addToBattle(keys)) === true,
    remove: async (key) => (await combatPanel.value?.removeFromBattle(key)) === true,
  }));

  /**
   * Мост движения для ходящего участника.
   *
   * Ресурс ОД ищется по признаку `turn_refill`, иначе по `auto_add`: кода
   * карточки в потребителе нет. Без ходящего или его листа план не строится.
   */
  const movementBridge = computed<GameSceneMovementBridge | null>(() => {
    const key = turnKey.value;
    if (key === null) return null;
    const version = combat.model.liveSheetByKey[key];
    if (version === undefined) return null;
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return null;

    const rules = combat.model.revisionRules;
    const resource =
      rules.find((rule) => {
        if (rule.type !== 'resource') return false;
        const spec = rule.spec as { turn_refill?: boolean; auto_add?: boolean } | undefined;

        return spec?.turn_refill === true;
      }) ??
      rules.find((rule) => {
        if (rule.type !== 'resource') return false;
        const spec = rule.spec as { auto_add?: boolean } | undefined;

        return spec?.auto_add === true;
      });
    if (resource === undefined) return null;
    const spec = resource.spec as { turn_refill?: boolean } | undefined;
    const overview = characterOverviewService.build(version, rules);
    const points = overview.resources.find((item) => item.ruleCode === resource.code);
    if (points === undefined) return null;
    const speed = combat.model.currentSpeedByKey[key] ?? {
      horizontal: { direction: null, stepsPerActionPoint: 0 },
      vertical: { direction: null, stepsPerActionPoint: 0 },
    };

    return {
      actorKey: key,
      battleId,
      battleVersion: gamePhpBattleContext.battleVersion,
      sheetVersion: combat.model.runtimeByKey[key]?.actualVersion ?? 1,
      rules,
      actorVersion: version,
      currentSpeed: speed,
      movementStep: movementContextService.resolveMovementStep(version, rules),
      characteristics: new Map(overview.characteristics.map((item) => [item.ruleCode, item.value])),
      actionPoints: { current: points.current.base, limit: points.max.base, refill: spec?.turn_refill === true },
      resourceCode: resource.code,
    };
  });

  /**
   * Видимые листы участников боя: подпись под именем фигуры на карте.
   *
   * `getBattleSheets` уже отдаёт только те листы, которые игрок вправе видеть.
   * Если ресурса ОД на листе нет (маска видимости), записи не будет; скрытый
   * профиль сюда просто не попадает.
   */
  const scenePieceStatuses = computed<Record<string, GameScenePieceStatus>>(() => {
    const statuses: Record<string, GameScenePieceStatus> = {};
    const model = combat.model;
    // Основной источник — листы боя; полная проекция участника страхует,
    // когда боевой лист ещё не перечитан, но шкала уже знает ОД и состояния.
    const versions = new Map<string, CharacterVersion>();
    for (const [key, projection] of Object.entries(model.runtimeByKey)) {
      if (projection.projectionLevel === 'full' && projection.version !== null) {
        versions.set(key, projection.version);
      }
    }
    for (const [key, version] of Object.entries(model.liveSheetByKey)) {
      versions.set(key, version);
    }
    for (const [key, version] of versions) {
      const points = combatCardModelService.combatActionPoints(version, model.revisionRules);
      const unconscious = version.states.some(
        (state) => state.stateRuleCode === UNCONSCIOUS_STATE_CODE && (state.value === undefined || state.value > 0),
      );
      const dead = version.states.some(
        (state) => state.stateRuleCode === DEAD_STATE_CODE && (state.value === undefined || state.value > 0),
      );
      // Заряды могут быть на листе без ходового ресурса: аура важнее подписи ОД.
      let electrocharge = 0;
      for (const state of version.states) {
        if (state.stateRuleCode !== ELECTROCHARGE_STATE_CODE) continue;
        electrocharge += Math.max(0, state.value ?? 1);
      }
      if (points === null && !unconscious && !dead && electrocharge === 0) continue;
      statuses[key] = { actionPoints: points?.current ?? null, unconscious, dead, electrocharge };
    }

    return statuses;
  });

  function preferredScene(list: GameSceneSummary[]): GameSceneSummary | null {
    return (
      list.find((scene) => scene.isCurrent && scene.isEnabled) ??
      list.find((scene) => scene.status === 'active' && scene.isEnabled) ??
      list.find((scene) => scene.status === 'preparing' && scene.isEnabled) ??
      list.find((scene) => scene.isEnabled) ??
      list[0] ??
      null
    );
  }

  async function loadScenes(): Promise<void> {
    scenesLoading.value = true;
    scenesError.value = null;
    try {
      const [list, folders] = await Promise.all([
        getGameSceneApi().listScenes(gameId.value),
        getGameSceneApi().getSceneFolders(gameId.value),
      ]);
      scenes.value = list.scenes;
      sceneFolders.value = folders.folders;
      if (previewSceneId.value !== null && !list.scenes.some((scene) => scene.id === previewSceneId.value)) {
        previewSceneId.value = null;
      }
      if (sceneId.value === null || !list.scenes.some((scene) => scene.id === sceneId.value)) {
        sceneId.value = previewSceneId.value ?? preferredScene(list.scenes)?.id ?? null;
      }
    } catch {
      scenesError.value = 'Не удалось загрузить сцены';
    } finally {
      scenesLoading.value = false;
    }
  }

  /** Сохраняет дерево папок сцен; исчезнувшие папки возвращают сцены в корень. */
  async function saveSceneFolders(folders: GameSceneFolder[]): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().saveSceneFolders(gameId.value, folders);
      await loadScenes();
    } catch {
      scenesError.value = 'Не удалось сохранить папки сцен';
    } finally {
      scenesBusy.value = false;
    }
  }

  /** Переносит сцену в папку и обновляет список. */
  async function moveSceneToFolder(scene: GameSceneSummary, folderCode: string): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().moveSceneToFolder(gameId.value, { sceneId: scene.id, folderCode });
      await loadScenes();
    } catch {
      scenesError.value = 'Не удалось переместить сцену в папку';
    } finally {
      scenesBusy.value = false;
    }
  }

  /** Показать сцену, не делая её текущей: предпросмотр ведущего. */
  function previewScene(scene: GameSceneSummary): void {
    previewSceneId.value = scene.id;
    sceneId.value = scene.id;
    managerOpen.value = false;
  }

  function returnToCurrent(): void {
    previewSceneId.value = null;
    sceneId.value = currentScene.value?.id ?? preferredScene(scenes.value)?.id ?? null;
  }

  /** Перечитать список и загруженную сцену после внешнего изменения. */
  async function afterSceneChange(changedId: number): Promise<void> {
    await loadScenes();
    if (sceneId.value === changedId) await sceneWorkspace.value?.reload();
  }

  async function setScenePhase(scene: GameSceneSummary, phase: GameScenePhase): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().setPhase({
        sceneId: scene.id,
        expectedStateVersion: scene.stateVersion,
        phase,
      });
      await afterSceneChange(scene.id);
    } catch {
      scenesError.value = 'Не удалось изменить состояние сцены';
    } finally {
      scenesBusy.value = false;
    }
  }

  async function updateSceneGrid(
    scene: GameSceneSummary,
    patch: { showGrid: boolean; snapToGrid: boolean },
  ): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().setGridOptions({
        sceneId: scene.id,
        expectedStateVersion: scene.stateVersion,
        showGrid: patch.showGrid,
        snapToGrid: patch.snapToGrid,
      });
      await afterSceneChange(scene.id);
    } catch {
      scenesError.value = 'Не удалось сохранить настройки сетки';
    } finally {
      scenesBusy.value = false;
    }
  }

  /**
   * Смена политики из управления сценами.
   *
   * Сцена в списке может быть не открыта в рабочей области, поэтому идём в API
   * напрямую, а не через контроллер просмотра. Конфликты расстановки сервер
   * возвращает списком — показываем их диалогом.
   */
  async function setScenePolicy(scene: GameSceneSummary, policy: GameBattlegroundPolicy): Promise<void> {
    if (scene.battlegroundPolicy === policy) return;
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().setPolicy({
        sceneId: scene.id,
        expectedStateVersion: scene.stateVersion,
        policy,
      });
      await afterSceneChange(scene.id);
    } catch (exception) {
      if (exception instanceof GameApiError && exception.code === 'GAME_SCENE_POLICY_CONFLICT') {
        const details = exception.details as { conflicts?: GameScenePolicyConflict[] } | null;
        policyConflicts.value = details?.conflicts ?? [];
        policyDialogOpen.value = true;
      } else {
        scenesError.value = gameSceneErrorMessage(exception, 'Не удалось сменить политику сцены');
      }
    } finally {
      scenesBusy.value = false;
    }
  }

  /** Настройки тумана из управления сценами: серверное состояние, применяется сразу. */
  async function updateSceneFog(
    scene: GameSceneSummary,
    patch: { fogEnabled?: boolean; fogUnknownZone?: boolean },
  ): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().setFogOptions({
        sceneId: scene.id,
        expectedStateVersion: scene.stateVersion,
        fogEnabled: patch.fogEnabled ?? scene.fogEnabled ?? false,
        fogUnknownZone: patch.fogUnknownZone ?? scene.fogUnknownZone ?? true,
      });
      await afterSceneChange(scene.id);
    } catch (exception) {
      scenesError.value = gameSceneErrorMessage(exception, 'Не удалось сохранить настройки тумана');
    } finally {
      scenesBusy.value = false;
    }
  }

  /** Сброс разведанного и воспоминаний всех игроков сцены. */
  async function resetSceneFog(scene: GameSceneSummary): Promise<void> {
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      await getGameSceneApi().resetFog(scene.id);
      await afterSceneChange(scene.id);
    } catch (exception) {
      scenesError.value = gameSceneErrorMessage(exception, 'Не удалось сбросить разведанное');
    } finally {
      scenesBusy.value = false;
    }
  }

  /** Запуск из управления: показываем сцену и открываем диалог состава. */
  function startScene(scene: GameSceneSummary): void {
    managerOpen.value = false;
    previewSceneId.value = null;
    sceneId.value = scene.id;
    pendingStart.value = true;
    tryStartPending();
  }

  function tryStartPending(): void {
    if (!pendingStart.value) return;
    const workspace = sceneWorkspace.value;
    if (workspace === null || workspace.sceneId !== sceneId.value || workspace.phase === null) return;
    pendingStart.value = false;
    workspace.requestStart();
  }

  /** Яркая кнопка расстановки: бросок инициативы с составом сцены, затем игра. */
  async function startScenePlay(): Promise<void> {
    const scene = selectedScene.value;
    if (scene === null || !canEdit.value) return;
    scenesBusy.value = true;
    scenesError.value = null;
    try {
      if (!scene.isCurrent) {
        await getGameSceneApi().setCurrent(scene.id);
        await loadScenes();
      }
      const fresh = scenes.value.find((item) => item.id === scene.id) ?? scene;
      const snapshot = await getGameApi().getGameStateSnapshot(gameId.value);
      const roster = await getGameSceneApi().getRoster(scene.id);
      const keys = gameScenePlayRosterService.combatKeys(roster.roster);
      // В PHP-режиме снимок состояния — заглушка без боя, поэтому наличие боя
      // спрашиваем у боевой панели; снимок остаётся для мока.
      const battleActive = (combatPanel.value?.isBattleActive() ?? false) || snapshot.battle !== null;

      if (battleActive) {
        const inScale = combatPanel.value?.activeScaleKeys() ?? combat.model.initiativeKeys;
        const missing = gameScenePlayRosterService.missingInScale(keys, inScale);
        if (missing.length > 0) {
          if (combatPanel.value === null) {
            throw new Error('Боевая панель не готова');
          }
          combatPanel.value.openJoinInitiative(missing);

          return;
        }

        await loadScenes();
        const refreshed = scenes.value.find((item) => item.id === scene.id) ?? fresh;
        if (refreshed.status === 'preparing') {
          await setScenePhase(refreshed, 'active');
        } else {
          await sceneWorkspace.value?.reload();
        }

        return;
      }

      if (combatPanel.value === null) return;
      combatPanel.value.openInitiative(keys);
    } catch {
      scenesError.value = 'Не удалось начать игру';
    } finally {
      scenesBusy.value = false;
    }
  }

  /**
   * Инициатива сохранена.
   *
   * Связанная сцена уже переведена сервером в «Идёт» вместе с фигурами
   * участников; если привязки не было (мок или сцена без боя), переводим
   * расстановку в игру вручную. Список сцен и сцену читаем заново.
   */
  function onInitiativeLaunched(): void {
    const scene = selectedScene.value;
    if (scene === null) return;
    void (async () => {
      await loadScenes();
      const fresh = scenes.value.find((item) => item.id === scene.id);
      if (fresh !== undefined && fresh.status === 'preparing') {
        await setScenePhase(fresh, 'active');
      } else {
        await sceneWorkspace.value?.reload();
      }
    })();
  }

  /** Бой завершён: сервер уже закрыл сцену, оболочке остаётся перечитать её. */
  function onBattleEnded(): void {
    turnKey.value = null;
    void loadScenes();
    void sceneWorkspace.value?.reload();
    combat.actions.refreshAfterAction();
    void combat.actions.refreshPendingOffers();
  }

  /**
   * Ход перешёл к другому участнику.
   *
   * Чат переключает говорящего; показ камеры — задача guard'а автофокуса:
   * иначе при входе в бой камера дёргалась бы дважды, а при догрузке фигур
   * не дёргалась бы вовсе.
   */
  function onTurn(participantId: string | null): void {
    turnKey.value = (participantId as CombatEntityKey | null) ?? null;
    chat.onTurn(participantId);
  }

  function onSceneChangeRequest(request: GameSceneChangeRequest): void {
    if (request.sceneId !== sceneId.value) sceneId.value = request.sceneId;
  }

  /**
   * От лица кого действуем: активный собеседник, затем ходящий, затем выбранный.
   *
   * Выбор фигуры и смена хода переводят собеседника, поэтому порядок совпадает
   * с тем, кого игрок видит действующим.
   */
  const actingActorKey = computed<CombatEntityKey | null>(() => {
    const speaker = combat.model.activeSpeakerKey;
    if (speaker !== null && speaker !== 'gm') return speaker as CombatEntityKey;

    return turnKey.value ?? sceneWorkspace.value?.selectedCombatKey ?? null;
  });

  /** Есть ли запускаемая проверка нужного режима: совместная или одиночная. */
  function canLaunchCheck(mode: 'solo' | 'pairwise'): boolean {
    return checkLaunchService
      .launchableChecks(combat.model.revisionRules)
      .some((rule) =>
        mode === 'pairwise' ? checkLaunchService.checkAllowsPairwise(rule) : checkLaunchService.checkAllowsSolo(rule),
      );
  }

  /** Клик по фигуре в игре: собираем меню под курсором, если есть что предложить. */
  async function onActorClick(summary: GameSceneActorSummary): Promise<void> {
    const actorKey = actingActorKey.value;
    // Действовать можно только от доступного лица: ведущий — от любого, игрок — от своего.
    const canAct = actorKey !== null && (combat.model.canEdit || combat.model.canActAs(actorKey));
    const actingKey = canAct ? actorKey : null;
    const targetKey = summary.key;
    // Записанные заклинания живут в полном листе: без проекции меню решит,
    // что заклинаний на себя нет, хотя они есть в предмете-носителе.
    const sequence = ++actorMenuSequence;
    await Promise.all(
      [actingKey, targetKey]
        .filter((key): key is CombatEntityKey => key !== null)
        .map((key) => combat.model.ensureRuntimeProjection(key).catch(() => undefined)),
    );
    if (sequence !== actorMenuSequence) return;
    const items = gameSceneActorMenuService.items({
      canSelect: summary.canSelect,
      canOpenCard:
        targetKey !== null &&
        combatCardModelService.combatCardCanEdit(
          targetKey,
          combat.model.canEdit,
          combat.model.currentUserId,
          combat.model.memberships,
        ),
      actingKey,
      targetKey,
      canPairwiseCheck: canLaunchCheck('pairwise'),
      canSoloCheck: canLaunchCheck('solo'),
      canCastSpell: targetKey !== null && actingKey !== null && combat.model.canCastSpellAt(actingKey, targetKey),
      canTurn: sceneWorkspace.value?.canTurnPiece(summary.pieceId) === true,
    });
    actorMenu.value = items.length === 0 ? null : { summary, actingKey, items };
  }

  function closeActorMenu(): void {
    actorMenu.value = null;
  }

  /** Пункт меню: закрываем меню и открываем окно с уже подставленной целью. */
  function onActorMenuSelect(code: GameSceneActorMenuCode): void {
    const menu = actorMenu.value;
    actorMenu.value = null;
    if (menu === null) return;
    const target = menu.summary.key;
    switch (code) {
      case 'select':
        sceneWorkspace.value?.selectPieceForControl(menu.summary.pieceId);
        break;
      case 'turn':
        sceneWorkspace.value?.beginTurn(menu.summary.pieceId);
        break;
      case 'card':
        if (target !== null) void combat.actions.onOpenCard(target);
        break;
      case 'attack':
        if (menu.actingKey !== null && target !== null) void combat.actions.openAttackFor(menu.actingKey, target);
        break;
      case 'spell':
        if (menu.actingKey !== null && target !== null) void combat.actions.openSpellFor(menu.actingKey, target);
        break;
      case 'check':
        if (menu.actingKey !== null && target !== null) void combat.actions.openCheckFor(menu.actingKey, target);
        break;
    }
  }

  onMounted(() => {
    document.documentElement.classList.add(SESSION_ROOT_CLASS);
  });
  onBeforeUnmount(() => {
    document.documentElement.classList.remove(SESSION_ROOT_CLASS);
  });

  function exit(): void {
    void router.push({ name: 'GameDetail', params: { id: gameId.value } });
  }

  const commands = useGameSessionCommands({
    combatModel: combat.model,
    combatActions: combat.actions,
    scenes,
    sceneId,
    panelLayout: panels.layout,
    sceneWorkspace,
    scenesBusy,
    previewActive,
    openManager: () => {
      managerOpen.value = true;
    },
    openMapManager: () => {
      mapManagerOpen.value = true;
    },
    openParticipants: () => sceneWorkspace.value?.openParticipants(),
    openSceneViewSettings: () => sceneWorkspace.value?.openViewSettings(),
    startScene: () => void startScenePlay(),
    endBattle: () => combatPanel.value?.endBattle() ?? Promise.resolve(),
    returnToCurrent,
    fullscreen: shellFullscreen.full,
    toggleFullscreen: () => void shellFullscreen.toggle(),
    togglePanel: panels.toggle,
  });

  watch(gameId, () => void loadScenes());
  watch(
    () => [currentScene.value?.battlegroundPolicy, currentScene.value?.status] as const,
    ([policy, status]) => combat.actions.setMovementFromMap(policy === 'assisted' && status === 'active'),
    { immediate: true },
  );
  watch(
    () => [sceneWorkspace.value?.sceneId, sceneWorkspace.value?.phase],
    () => tryStartPending(),
  );
  watch(
    () => combat.model.sessionRunning,
    (running) => {
      if (running) return;
      turnKey.value = null;
      void loadScenes();
      void sceneWorkspace.value?.reload();
    },
  );
  onMounted(() => void loadScenes());

  return {
    canEdit,
    combat,
    chat,
    combatPanel,
    scenes,
    sceneFolders,
    selectedScene,
    currentScene,
    previewActive,
    previewSceneId,
    combatSceneId,
    battleRoster,
    movementBridge,
    scenePieceStatuses,
    turnKey,
    turnName,
    turnMetrics,
    actorMenu,
    scenesLoading,
    scenesBusy,
    scenesError,
    sceneId,
    sceneWorkspace,
    managerOpen,
    mapManagerOpen,
    policyConflicts,
    policyDialogOpen,
    panels,
    lifecycleCommands: commands.lifecycleCommands,
    gameCommands: commands.gameCommands,
    sceneCommands: commands.sceneCommands,
    panelToggles: commands.panelToggles,
    previewScene,
    returnToCurrent,
    setScenePhase,
    updateSceneGrid,
    setScenePolicy,
    updateSceneFog,
    resetSceneFog,
    saveSceneFolders,
    moveSceneToFolder,
    startScene,
    onInitiativeLaunched,
    onBattleEnded,
    onTurn,
    onSceneChangeRequest,
    onActorClick,
    onActorMenuSelect,
    closeActorMenu,
    exit,
    reloadScenes: loadScenes,
  };
}
