import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { ProcessContinueHint } from '@/modules/Roleplay/Game/Dto/ProcessContinueHint';
import type { ProcessNotice } from '@/modules/Roleplay/Game/Dto/ProcessNotice';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { asProcessAbilitySpec } from '@/modules/Roleplay/Game/Utils/combatActions';

/** Уведомления о ходе процесса: выполненные шаги и прерывание. */
export class ProcessNoticeService {
  /**
   * Уведомление о новом выполненном шаге.
   *
   * @param previous Сессия до обновления.
   * @param next Сессия после обновления.
   * @param entityKey Участник.
   * @param rules Правила ревизии.
   *
   * @returns Уведомление или null, если шаг не менялся.
   */
  completedStep(
    previous: ProcessSession | null | undefined,
    next: ProcessSession | null | undefined,
    entityKey: CombatEntityKey,
    rules: Rule[],
  ): ProcessNotice | null {
    if (!next || next.currentStepStatus !== 'completed') return null;
    if (previous && previous.currentStepCode === next.currentStepCode && previous.currentStepStatus === 'completed') {
      return null;
    }
    const rule = rules.find((entry) => entry.code === next.processRuleCode);
    const spec = rule ? asProcessAbilitySpec(rule) : null;
    const step = spec?.steps.find((entry) => entry.code === next.currentStepCode);
    const name = rule?.name ?? next.processRuleCode;
    const stepName = step?.name ?? next.currentStepCode;
    const canContinue = (next.availableSteps?.length ?? 0) > 0;

    return {
      text: `${name}: шаг «${stepName}» выполнен`,
      entityKey,
      ...(canContinue ? { continueLabel: 'Продолжить' } : {}),
    };
  }

  /**
   * Подсказка о процессе, который ждёт выбора следующего шага.
   *
   * Нужна боевой панели: всплывающее уведомление живёт несколько секунд,
   * а кнопка продолжения должна оставаться на виду, пока выбор не сделан.
   *
   * @param session Сессия процесса участника.
   * @param rules Правила ревизии.
   *
   * @returns Подсказка или null, если продолжать нечего.
   */
  continueHint(session: ProcessSession | null | undefined, rules: Rule[]): ProcessContinueHint | null {
    if (!session || session.currentStepStatus !== 'completed') return null;
    if ((session.availableSteps?.length ?? 0) === 0) return null;
    const rule = rules.find((entry) => entry.code === session.processRuleCode);
    const spec = rule ? asProcessAbilitySpec(rule) : null;
    const step = spec?.steps.find((entry) => entry.code === session.currentStepCode);
    const name = rule?.name ?? session.processRuleCode;
    const stepName = step?.name ?? session.currentStepCode;

    return {
      entityKey: session.entityKey,
      text: `Процесс «${name}»: шаг «${stepName}» выполнен. Вас ждут — выберите следующий шаг.`,
      actionLabel: 'Продолжить',
    };
  }

  /**
   * Уведомление о прерывании процесса.
   *
   * @param name Название процесса.
   * @param entityKey Участник.
   *
   * @returns Уведомление.
   */
  aborted(name: string, entityKey: CombatEntityKey): ProcessNotice {
    return { text: `${name}: процесс прерван`, entityKey };
  }
}
