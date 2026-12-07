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
        id: 'fullscreen',
        group: 'session',
        title: input.fullscreen.value ? 'Выйти из полноэкранного режима' : 'На весь экран',
        icon: input.fullscreen.value ? 'mdi-fullscreen-exit' : 'mdi-fullscreen',
        visible: true,
        run: input.toggleFullscreen,
      },
      {
        id: 'end-battle',
        group: 'session',
        title: 'Завершить бой',
        icon: 'mdi-sword-cross',
        color: 'warning',
        visible: model.canEdit && model.sessionRunning && model.initiativeKeys.length > 0,
        run: () => void input.endBattle(),
      },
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
      {
        id: 'manage-maps',
        group: 'game',
        title: 'Управление картами',
        icon: 'mdi-map-legend',
        visible: true,
        run: input.openMapManager,
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const selectedScene = computed(() => input.scenes.value.find((scene) => scene.id === input.sceneId.value) ?? null);

  const sceneCommands = computed<SessionCommand[]>(() => {
    const editable = input.combatModel.canEdit;
    const selected = selectedScene.value;
    const workspace = input.sceneWorkspace.value;
    const sceneOpen = input.panelLayout.value.some((panel) => panel.id === 'scene' && panel.visible);
    const mode = workspace?.actionMode ?? 'select';
    const commands: SessionCommand[] = [
      {
        id: 'start-scene',
        group: 'scene',
        title: 'Начать игру',
        icon: 'mdi-play-circle',
        accent: true,
        color: 'primary',
        visible: editable && selected !== null && selected.isEnabled && selected.status === 'preparing',
        disabled: input.scenesBusy.value,
        run: input.startScene,
      },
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
        id: 'manage-scenes',
        group: 'scene',
        title: 'Управление сценами',
        icon: 'mdi-tune-variant',
        visible: editable,
        run: input.openManager,
      },
      {
        id: 'scene-view-settings',
        group: 'scene',
        title: 'Настройки сцены',
        icon: 'mdi-eye-settings-outline',
        visible: sceneOpen && input.sceneId.value !== null && workspace !== null,
        run: input.openSceneViewSettings,
      },
      {
        id: 'manage-participants',
        group: 'scene',
        title: 'Участники',
        icon: 'mdi-account-multiple-outline',
        visible: editable && sceneOpen && input.sceneId.value !== null,
        run: input.openParticipants,
      },
      {
        id: 'back-to-current',
        group: 'scene',
        title: 'К текущей сцене',
        icon: 'mdi-map-marker-check-outline',
        visible: input.previewActive.value,
        run: input.returnToCurrent,
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const panelToggles = computed<SessionCommand[]>(() =>
    input.panelLayout.value.map((panel) => ({
      id: `panel-${panel.id}`,
      group: 'panel',
      panelId: panel.id,
      title: SESSION_PANEL_META[panel.id].title,
      icon: SESSION_PANEL_META[panel.id].icon,
      visible: true,
      active: panel.visible,
      run: () => input.togglePanel(panel.id),
    })),
  );

  return { lifecycleCommands, gameCommands, sceneCommands, panelToggles };
}
