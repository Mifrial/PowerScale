import { computed, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useGameSessionCommands } from '@/modules/Roleplay/Game/Composables/useGameSessionCommands';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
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

function layout(initiative: boolean, chat: boolean, map: boolean): SessionPanelLayout[] {
  return [
    { id: 'initiative', visible: initiative, width: 340, grow: false },
    { id: 'chat', visible: chat, width: 420, grow: !map },
    { id: 'map', visible: map, width: 0, grow: map },
  ];
}

function setup(overrides: { canEdit?: boolean; scenes?: GameSceneSummary[]; sceneId?: number } = {}) {
  const scenes = ref(overrides.scenes ?? [scene(1, { isCurrent: true }), scene(2, { status: 'preparing' })]);
  const sceneId = ref(overrides.sceneId ?? 2);
  const panelLayout = computed(() => layout(false, true, true));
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

    const sceneCommand = commands.mapCommands.value.find((command) => command.id === 'scenes');
    expect(sceneCommand?.items?.map((item) => item.id)).toEqual(['1', '2']);
    expect(sceneCommand?.items?.find((item) => item.id === '2')?.active).toBe(true);
    expect(commands.mapCommands.value.some((command) => command.id === 'make-current')).toBe(true);
  });

  it('игроку не показывает выбор сцен и «Сделать текущей»', () => {
    const { commands } = setup({ canEdit: false, sceneId: 2 });

    expect(commands.mapCommands.value.some((command) => command.id === 'scenes')).toBe(false);
    expect(commands.mapCommands.value.some((command) => command.id === 'make-current')).toBe(false);
    expect(commands.mapCommands.value.some((command) => command.id === 'roof')).toBe(true);
  });

  it('не предлагает «Сделать текущей» для уже текущей или черновой сцены', () => {
    const { commands } = setup({ canEdit: true, scenes: [scene(1, { isCurrent: true })], sceneId: 1 });
    expect(commands.mapCommands.value.some((command) => command.id === 'make-current')).toBe(false);

    const draft = setup({ canEdit: true, scenes: [scene(3, { status: 'draft' })], sceneId: 3 });
    expect(draft.commands.mapCommands.value.some((command) => command.id === 'make-current')).toBe(false);
  });

  it('команды игры вызывают обработчики боевой панели', () => {
    const { commands, actions } = setup();
    const check = commands.gameCommands.value.find((command) => command.id === 'check');

    check?.run?.();
    expect(actions.openCheckLaunch).toHaveBeenCalledTimes(1);
  });
});
