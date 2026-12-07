import { computed, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useGameSessionCommands } from '@/modules/Roleplay/Game/Composables/useGameSessionCommands';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameSceneWorkspaceHandle } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';

function scene(id: number, overrides: Partial<GameSceneSummary> = {}): GameSceneSummary {
  return {
    id,
    gameId: 5,
    sourceLocationId: null,
    sourceVersion: null,
    name: `Сцена ${id}`,
    folderCode: '',
    description: '',
    resolution: 64,
    schemaVersion: 1,
    lighting: 'day',
    weather: 'none',
    allowBlockedPlacement: false,
    status: 'active',
    battlegroundPolicy: 'freeform',
    isCurrent: false,
    isEnabled: true,
    showGrid: true,
    snapToGrid: true,
    geometryVersion: 1,
    stateVersion: 1,
    createdAt: 0,
    updatedAt: 0,
    ...overrides,
  };
}

function layout(initiative: boolean, chat: boolean, sceneVisible: boolean): SessionPanelLayout[] {
  return [
    { id: 'initiative', visible: initiative, width: 340, grow: false },
    { id: 'chat', visible: chat, width: 420, grow: !sceneVisible },
    { id: 'scene', visible: sceneVisible, width: 0, grow: sceneVisible },
  ];
}

function workspace(overrides: Partial<GameSceneWorkspaceHandle> = {}): GameSceneWorkspaceHandle {
  return {
    requestSceneChange: vi.fn(),
    setActionMode: vi.fn(),
    requestStart: vi.fn(),
    reload: vi.fn().mockResolvedValue(undefined),
    openParticipants: vi.fn(),
    openViewSettings: vi.fn(),
    followTurn: vi.fn(),
    focusTurn: vi.fn().mockReturnValue(false),
    loaded: true,
    selectPieceForControl: vi.fn(),
    canTurnPiece: vi.fn().mockReturnValue(false),
    beginTurn: vi.fn(),
    describeActor: vi.fn().mockReturnValue(null),
    actionMode: 'select',
    selectedCombatKey: null,
    canMove: false,
    phase: 'preparing',
    phaseLabel: 'Расстановка',
    sceneId: 2,
    ...overrides,
  };
}

function setup(
  overrides: {
    canEdit?: boolean;
    scenes?: GameSceneSummary[];
    sceneId?: number;
    sceneVisible?: boolean;
    handle?: GameSceneWorkspaceHandle | null;
    busy?: boolean;
    preview?: boolean;
    fullscreen?: boolean;
    battleActive?: boolean;
  } = {},
) {
  const scenes = ref(overrides.scenes ?? [scene(1, { isCurrent: true }), scene(2, { status: 'preparing' })]);
  const sceneId = ref(overrides.sceneId ?? 2);
  const sceneVisible = overrides.sceneVisible ?? true;
  const panelLayout = computed(() => layout(false, true, sceneVisible));
  const sceneWorkspace = ref<GameSceneWorkspaceHandle | null>(
    overrides.handle === undefined ? workspace() : overrides.handle,
  );
  const combatModel = {
    chatId: 10,
    canEdit: overrides.canEdit ?? true,
    sessionRunning: true,
    statusUpdating: false,
    initiativeKeys: overrides.battleActive === true ? ['character:1'] : [],
  } as unknown as GameCombatPanelModel;
  const actions = {
    openCheckLaunch: vi.fn(),
    openAttackLaunch: vi.fn(),
    openSpellLaunch: vi.fn(),
    openActionLaunch: vi.fn(),
    stopSession: vi.fn(),
  } as unknown as GameCombatPanelActions;
  const openManager = vi.fn();
  const openMapManager = vi.fn();
  const openParticipants = vi.fn();
  const openSceneViewSettings = vi.fn();
  const startScene = vi.fn();
  const endBattle = vi.fn().mockResolvedValue(undefined);
  const returnToCurrent = vi.fn();
  const toggleFullscreen = vi.fn();

  const commands = useGameSessionCommands({
    combatModel,
    combatActions: actions,
    scenes,
    sceneId,
    panelLayout,
    sceneWorkspace,
    scenesBusy: computed(() => overrides.busy ?? false),
    previewActive: computed(() => overrides.preview ?? false),
    openManager,
    openMapManager,
    openParticipants,
    openSceneViewSettings,
    startScene,
    endBattle,
    returnToCurrent,
    fullscreen: computed(() => overrides.fullscreen ?? false),
    toggleFullscreen,
    togglePanel: vi.fn(),
  });

  return {
    commands,
    actions,
    scenes,
    sceneId,
    openManager,
    openMapManager,
    openParticipants,
    openSceneViewSettings,
    startScene,
    endBattle,
    returnToCurrent,
    toggleFullscreen,
  };
}

describe('useGameSessionCommands', () => {
  it('ведущему показывает управление сценами, игроку — нет', () => {
    const master = setup({ canEdit: true });
    expect(master.commands.sceneCommands.value.some((command) => command.id === 'manage-scenes')).toBe(true);

    const player = setup({ canEdit: false });
    expect(player.commands.sceneCommands.value.some((command) => command.id === 'manage-scenes')).toBe(false);
  });

  it('открывает управление картами из рейла', () => {
    const { commands, openMapManager } = setup();
    const command = commands.gameCommands.value.find((item) => item.id === 'manage-maps');
    expect(command?.title).toBe('Управление картами');
    command?.run?.();
    expect(openMapManager).toHaveBeenCalledTimes(1);
  });

  it('открывает управление сценами по команде рейла', () => {
    const { commands, openManager } = setup();
    commands.sceneCommands.value.find((command) => command.id === 'manage-scenes')?.run?.();

    expect(openManager).toHaveBeenCalledTimes(1);
  });

  it('единый блок участников доступен ведущему при открытой сцене', () => {
    const master = setup({ canEdit: true, sceneVisible: true });
    const command = master.commands.sceneCommands.value.find((item) => item.id === 'manage-participants');
    expect(command?.group).toBe('scene');
    command?.run?.();
    expect(master.openParticipants).toHaveBeenCalledTimes(1);

    const player = setup({ canEdit: false, sceneVisible: true });
    expect(player.commands.sceneCommands.value.some((item) => item.id === 'manage-participants')).toBe(false);

    const closed = setup({ canEdit: true, sceneVisible: false });
    expect(closed.commands.sceneCommands.value.some((item) => item.id === 'manage-participants')).toBe(false);
  });

  it('яркая кнопка старта видна только на расстановке у ведущего', () => {
    const preparing = setup({ sceneId: 2, canEdit: true });
    const start = preparing.commands.sceneCommands.value.find((command) => command.id === 'start-scene');
    expect(start?.accent).toBe(true);
    expect(start?.disabled).toBe(false);

    const active = setup({ scenes: [scene(4, { status: 'active', isCurrent: true })], sceneId: 4 });
    expect(active.commands.sceneCommands.value.some((command) => command.id === 'start-scene')).toBe(false);

    const player = setup({ sceneId: 2, canEdit: false });
    expect(player.commands.sceneCommands.value.some((command) => command.id === 'start-scene')).toBe(false);
  });

  it('яркая кнопка блокируется, пока идёт запуск', () => {
    const { commands } = setup({ sceneId: 2, busy: true });
    expect(commands.sceneCommands.value.find((command) => command.id === 'start-scene')?.disabled).toBe(true);
  });

  it('яркая кнопка вызывает запуск, а не смену фазы напрямую', () => {
    const { commands, startScene } = setup({ sceneId: 2 });
    commands.sceneCommands.value.find((command) => command.id === 'start-scene')?.run?.();

    expect(startScene).toHaveBeenCalledTimes(1);
  });

  it('возврат к текущей сцене виден только в режиме просмотра', () => {
    const preview = setup({ preview: true });
    expect(preview.commands.sceneCommands.value.some((command) => command.id === 'back-to-current')).toBe(true);
    preview.commands.sceneCommands.value.find((command) => command.id === 'back-to-current')?.run?.();
    expect(preview.returnToCurrent).toHaveBeenCalledTimes(1);

    const normal = setup({ preview: false });
    expect(normal.commands.sceneCommands.value.some((command) => command.id === 'back-to-current')).toBe(false);
  });

  it('команды игры вызывают обработчики боевой панели', () => {
    const { commands, actions } = setup();
    const check = commands.gameCommands.value.find((command) => command.id === 'check');

    check?.run?.();
    expect(actions.openCheckLaunch).toHaveBeenCalledTimes(1);
  });

  it('остановка сессии живёт в блоке выхода, а не среди игровых действий', () => {
    const { commands, actions } = setup();

    expect(commands.gameCommands.value.some((command) => command.id === 'stop-session')).toBe(false);
    const stop = commands.lifecycleCommands.value.find((command) => command.id === 'stop-session');
    expect(stop?.group).toBe('session');
    stop?.run?.();
    expect(actions.stopSession).toHaveBeenCalledTimes(1);
  });

  it('игроку не показывает остановку сессии', () => {
    const { commands } = setup({ canEdit: false });

    expect(commands.lifecycleCommands.value.some((command) => command.id === 'stop-session')).toBe(false);
  });

  it('завершает бой из рейла, пока шкала активна', () => {
    const { commands, endBattle } = setup({ battleActive: true });
    const command = commands.lifecycleCommands.value.find((item) => item.id === 'end-battle');

    expect(command?.title).toBe('Завершить бой');
    command?.run?.();
    expect(endBattle).toHaveBeenCalledTimes(1);
  });

  it('не показывает завершение боя без активной шкалы и игроку', () => {
    const idle = setup({ battleActive: false });
    expect(idle.commands.lifecycleCommands.value.some((command) => command.id === 'end-battle')).toBe(false);

    const player = setup({ canEdit: false, battleActive: true });
    expect(player.commands.lifecycleCommands.value.some((command) => command.id === 'end-battle')).toBe(false);
  });

  it('режим действий доступен только при открытой сцене', () => {
    const closed = setup({ sceneVisible: false });
    expect(closed.commands.sceneCommands.value.some((command) => command.id === 'scene-action-mode')).toBe(false);

    const open = setup({ sceneVisible: true });
    expect(open.commands.sceneCommands.value.some((command) => command.id === 'scene-action-mode')).toBe(true);
  });

  it('перенос недоступен без выделенной фигуры, выбор — доступен', () => {
    const { commands } = setup({ handle: workspace({ actionMode: 'select', canMove: false }) });
    const modeCommand = commands.sceneCommands.value.find((command) => command.id === 'scene-action-mode');
    const move = modeCommand?.items?.find((item) => item.id === 'move');
    const select = modeCommand?.items?.find((item) => item.id === 'select');

    expect(select?.active).toBe(true);
    expect(move?.disabled).toBe(true);
    expect(modeCommand?.compactMenu).toBe(true);
    expect(modeCommand?.hoverMenu).toBe(true);
  });

  it('переключение режима уходит в рабочую область сцены', () => {
    const setActionMode = vi.fn();
    const { commands } = setup({ handle: workspace({ canMove: true, setActionMode }) });
    const modeCommand = commands.sceneCommands.value.find((command) => command.id === 'scene-action-mode');

    modeCommand?.items?.find((item) => item.id === 'move')?.run();
    expect(setActionMode).toHaveBeenCalledWith('move');
  });

  it('переключатели панелей идут в порядке раскладки и знают свою панель', () => {
    const { commands } = setup();

    expect(commands.panelToggles.value.map((command) => command.panelId)).toEqual(['initiative', 'chat', 'scene']);
  });

  it('настройки сцены доступны и ведущему, и игроку при открытой сцене', () => {
    const master = setup({ canEdit: true, sceneVisible: true });
    const command = master.commands.sceneCommands.value.find((item) => item.id === 'scene-view-settings');
    expect(command?.group).toBe('scene');
    command?.run?.();
    expect(master.openSceneViewSettings).toHaveBeenCalledTimes(1);

    const player = setup({ canEdit: false, sceneVisible: true });
    expect(player.commands.sceneCommands.value.some((item) => item.id === 'scene-view-settings')).toBe(true);

    const closed = setup({ sceneVisible: false });
    expect(closed.commands.sceneCommands.value.some((item) => item.id === 'scene-view-settings')).toBe(false);
  });

  it('крыша живёт в управлении картой, а не в рейле', () => {
    const { commands } = setup({ sceneVisible: true });

    expect(commands.sceneCommands.value.some((command) => command.id === 'roof')).toBe(false);
  });

  it('переключатель оверлея меняет иконку и доступен игроку', () => {
    const player = setup({ canEdit: false });
    const command = player.commands.lifecycleCommands.value.find((item) => item.id === 'fullscreen');

    expect(command?.icon).toBe('mdi-fullscreen');
    command?.run?.();
    expect(player.toggleFullscreen).toHaveBeenCalled();

    const full = setup({ fullscreen: true });
    expect(full.commands.lifecycleCommands.value.find((item) => item.id === 'fullscreen')?.icon).toBe(
      'mdi-fullscreen-exit',
    );
  });
});
