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
    toggleRoof: vi.fn(),
    setActionMode: vi.fn(),
    actionMode: 'select',
    canMove: false,
    phase: 'preparing',
    phaseLabel: 'Расстановка',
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
  } as unknown as GameCombatPanelModel;
  const actions = {
    openCheckLaunch: vi.fn(),
    openAttackLaunch: vi.fn(),
    openSpellLaunch: vi.fn(),
    openActionLaunch: vi.fn(),
    stopSession: vi.fn(),
  } as unknown as GameCombatPanelActions;

  const commands = useGameSessionCommands({
    combatModel,
    combatActions: actions,
    scenes,
    sceneId,
    panelLayout,
    sceneWorkspace,
    selectScene: vi.fn(),
    makeCurrent: vi.fn(),
    toggleRoof: vi.fn(),
    togglePanel: vi.fn(),
  });

  return { commands, actions, scenes, sceneId };
}

describe('useGameSessionCommands', () => {
  it('ведущему показывает список сцен и «Сделать текущей» для не текущей сцены', () => {
    const { commands } = setup({ canEdit: true, sceneId: 2 });

    const sceneCommand = commands.sceneCommands.value.find((command) => command.id === 'scenes');
    expect(sceneCommand?.items?.map((item) => item.id)).toEqual(['1', '2']);
    expect(sceneCommand?.items?.find((item) => item.id === '2')?.active).toBe(true);
    expect(commands.sceneCommands.value.some((command) => command.id === 'make-current')).toBe(true);
  });

  it('игроку не показывает выбор сцен и «Сделать текущей»', () => {
    const { commands } = setup({ canEdit: false, sceneId: 2 });

    expect(commands.sceneCommands.value.some((command) => command.id === 'scenes')).toBe(false);
    expect(commands.sceneCommands.value.some((command) => command.id === 'make-current')).toBe(false);
    expect(commands.sceneCommands.value.some((command) => command.id === 'roof')).toBe(true);
  });

  it('не предлагает «Сделать текущей» для уже текущей или черновой сцены', () => {
    const { commands } = setup({ canEdit: true, scenes: [scene(1, { isCurrent: true })], sceneId: 1 });
    expect(commands.sceneCommands.value.some((command) => command.id === 'make-current')).toBe(false);

    const draft = setup({ canEdit: true, scenes: [scene(3, { status: 'draft' })], sceneId: 3 });
    expect(draft.commands.sceneCommands.value.some((command) => command.id === 'make-current')).toBe(false);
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

    expect(commands.lifecycleCommands.value).toHaveLength(0);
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
});
