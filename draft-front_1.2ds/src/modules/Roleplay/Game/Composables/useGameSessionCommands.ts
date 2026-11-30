import { computed } from 'vue';
import type { GameSessionCommandInput } from '@/modules/Roleplay/Game/Interface/GameSessionCommandInput';
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';
import { SESSION_PANEL_META } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_META';

/** Команды рейла: игровые действия, команды карты и переключатели панелей. */
export function useGameSessionCommands(input: GameSessionCommandInput) {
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
        id: 'stop-session',
        group: 'game',
        title: 'Остановить сессию',
        icon: 'mdi-stop-circle-outline',
        visible: model.canEdit && model.sessionRunning,
        disabled: model.statusUpdating,
        run: () => void actions.stopSession(),
      },
    ];

    return commands.filter((command) => command.visible);
  });

  const selectedScene = computed(() => input.scenes.value.find((scene) => scene.id === input.sceneId.value) ?? null);

  const mapCommands = computed<SessionCommand[]>(() => {
    const editable = input.combatModel.canEdit;
    const scenes = input.scenes.value;
    const selected = selectedScene.value;
    const commands: SessionCommand[] = [
      {
        id: 'scenes',
        group: 'map',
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
        group: 'map',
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
        group: 'map',
        title: 'Крыша',
        icon: 'mdi-home-roof',
        visible:
          input.panelLayout.value.some((panel) => panel.id === 'map' && panel.visible) && input.sceneId.value !== null,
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

  return { gameCommands, mapCommands, panelToggles };
}
