import { computed } from 'vue';
import type { GameSessionCommandInput } from '@/modules/Roleplay/Game/Interface/GameSessionCommandInput';
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';
import { SESSION_PANEL_META } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_META';

/**
 * Команды рейла: жизненный цикл сессии, игровые действия, команды сцены
 * и переключатели панелей.
 */
export function useGameSessionCommands(input: GameSessionCommandInput) {
  const lifecycleCommands = computed<SessionCommand[]>(() => {
    const model = input.combatModel;
    const commands: SessionCommand[] = [
      {
        id: 'stop-session',
        group: 'session',
        title: 'Остановить сессию',
        icon: 'mdi-stop-circle-outline',
        color: 'error',
        visible: model.canEdit && model.sessionRunning,
        disabled: model.statusUpdating,
        run: () => void input.combatActions.stopSession(),
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const gameCommands = computed<SessionCommand[]>(() => {
    const model = input.combatModel;
    const actions = input.combatActions;
    const commands: SessionCommand[] = [
      {
        id: 'check',
        group: 'game',
        title: 'Проверка',
        icon: 'mdi-shield-check-outline',
        visible: model.chatId !== null,
        run: () => void actions.openCheckLaunch(),
      },
      {
        id: 'attack',
        group: 'game',
        title: 'Атака',
        icon: 'mdi-sword-cross',
        visible: model.chatId !== null,
        run: () => void actions.openAttackLaunch(),
      },
      {
        id: 'spell',
        group: 'game',
        title: 'Заклинание',
        icon: 'mdi-auto-fix',
        visible: model.chatId !== null,
        run: () => void actions.openSpellLaunch(),
      },
      {
        id: 'action',
        group: 'game',
        title: 'Действие',
        icon: 'mdi-run-fast',
        visible: model.chatId !== null,
        run: () => void actions.openActionLaunch(),
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const selectedScene = computed(() => input.scenes.value.find((scene) => scene.id === input.sceneId.value) ?? null);

  const sceneCommands = computed<SessionCommand[]>(() => {
    const editable = input.combatModel.canEdit;
    const scenes = input.scenes.value;
    const selected = selectedScene.value;
    const workspace = input.sceneWorkspace.value;
    const sceneOpen = input.panelLayout.value.some((panel) => panel.id === 'scene' && panel.visible);
    const mode = workspace?.actionMode ?? 'select';
    const commands: SessionCommand[] = [
      {
        id: 'scene-action-mode',
        group: 'scene',
        title: 'Действия',
        icon: mode === 'move' ? 'mdi-translate' : 'mdi-cursor-default',
        visible: sceneOpen && input.sceneId.value !== null && workspace !== null,
        hoverMenu: true,
        compactMenu: true,
        items: [
          {
            id: 'select',
            title: 'Выделение',
            icon: 'mdi-cursor-default',
            active: mode === 'select',
            run: () => workspace?.setActionMode('select'),
          },
          {
            id: 'move',
            title: 'Движение',
            icon: 'mdi-translate',
            active: mode === 'move',
            disabled: workspace?.canMove === false,
            run: () => workspace?.setActionMode('move'),
          },
        ],
      },
      {
        id: 'scenes',
        group: 'scene',
        title: 'Сцены',
        icon: 'mdi-map-marker-path',
        visible: editable && scenes.length > 0,
        items: scenes.map((scene) => ({
          id: String(scene.id),
          title: scene.name,
          active: scene.id === input.sceneId.value,
          run: () => input.selectScene(scene),
        })),
      },
      {
        id: 'make-current',
        group: 'scene',
        title: 'Сделать текущей',
        icon: 'mdi-check-decagram-outline',
        visible:
          editable &&
          selected !== null &&
          !selected.isCurrent &&
          (selected.status === 'preparing' || selected.status === 'active'),
        run: input.makeCurrent,
      },
      {
        id: 'roof',
        group: 'scene',
        title: 'Крыша',
        icon: 'mdi-home-roof',
        visible:
          input.panelLayout.value.some((panel) => panel.id === 'scene' && panel.visible) &&
          input.sceneId.value !== null,
        run: input.toggleRoof,
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const panelToggles = computed<SessionCommand[]>(() =>
    input.panelLayout.value.map((panel) => ({
      id: `panel-${panel.id}`,
      group: 'panel',
      title: SESSION_PANEL_META[panel.id].title,
      icon: SESSION_PANEL_META[panel.id].icon,
      visible: true,
      active: panel.visible,
      run: () => input.togglePanel(panel.id),
    })),
  );

  return { lifecycleCommands, gameCommands, sceneCommands, panelToggles };
}
