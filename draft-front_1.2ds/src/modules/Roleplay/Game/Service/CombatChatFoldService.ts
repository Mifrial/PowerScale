import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';
import type { ChatFoldChild } from '@/modules/Messages/Chat/Dto/ChatFoldChild';
import type { ChatFoldNode } from '@/modules/Messages/Chat/Dto/ChatFoldNode';
import { ATTACK_CALC_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Attack/ATTACK_CALC_ATTACHMENT_TYPE';
import {
  COMBAT_CHAT_ATTACK,
  COMBAT_CHAT_BATTLE,
  COMBAT_CHAT_CHECK,
  COMBAT_CHAT_INITIATIVE,
  COMBAT_CHAT_ROUND,
  COMBAT_CHAT_SESSION,
  COMBAT_CHAT_SPELL,
  COMBAT_CHAT_TURN,
} from '@/modules/Roleplay/Game/Constant/Combat/COMBAT_CHAT_FOLD_KINDS';
import type { CombatChatFoldGroup } from '@/modules/Roleplay/Game/Dto/CombatChatFoldGroup';

export class CombatChatFoldService {
  private firstChildId(child: ChatFoldChild): number {
    if (child.type === 'message') return child.message.id;

    return child.fold.messageIds[0] ?? 0;
  }

  private parentKindOf(kind: string): string {
    if (kind === COMBAT_CHAT_ATTACK) return COMBAT_CHAT_TURN;
    if (kind === COMBAT_CHAT_SPELL) return COMBAT_CHAT_TURN;
    if (kind === COMBAT_CHAT_CHECK) return COMBAT_CHAT_TURN;
    if (kind === COMBAT_CHAT_INITIATIVE) return COMBAT_CHAT_ROUND;
    if (kind === COMBAT_CHAT_TURN) return COMBAT_CHAT_ROUND;
    if (kind === COMBAT_CHAT_ROUND) return COMBAT_CHAT_BATTLE;
    if (kind === COMBAT_CHAT_BATTLE) return COMBAT_CHAT_SESSION;

    return COMBAT_CHAT_SESSION;
  }

  private injurySummary(text: string): string | null {
    if (text.includes('не получает увечье')) return null;
    const match = text.match(/^(.*) получает(?: (постоянное|временное|смертельное))? увечье с силой (\d+)/m);
    if (!match) return null;
    const target = match[1].trim();
    const attrs: string[] = [];
    if (match[2] === 'постоянное' || match[2] === 'временное') attrs.push(match[2]);
    if (text.includes('обезображивает')) attrs.push('обезображивающее');
    if (text.includes('смертельно') || match[2] === 'смертельное') attrs.push('смертельное');
    const adj = attrs.length > 0 ? `${attrs.join(' ')} ` : '';

    return `${target} получает ${adj}увечье силой ${match[3]}.`;
  }

  private rushSummary(text: string): string | null {
    if (text.includes('Успех: без помехи действия')) return 'Помехи после удара нет.';
    if (text.includes('Провал: помеха действия остаётся')) return 'Помеха после удара остаётся.';

    return null;
  }

  private declineSummary(text: string, includeClear = false): string | null {
    if (includeClear) {
      const clear = text.match(/^(.*) выдерживает истощение[^\n]*— без Упадка сил\./m);
      if (clear) return `${clear[1].trim()} выдерживает истощение — без Упадка сил.`;
    }
    const match = text.match(/^(.*) не выдерживает истощение[^\n]*— (Слабость|Обессилен|Потеря сознания)\./m);
    if (!match) return null;
    const target = match[1].trim();
    const verb = match[2] === 'Слабость' ? 'ослаблен' : match[2] === 'Обессилен' ? 'обессилен' : 'потерял сознание';

    return `${target} ${verb}!`;
  }

  private compact(text: string): string {
    return text.replace(/\s+/g, ' ').trim();
  }

  private exhaustionAmount(text: string): number {
    const match = text.match(/наносит (\d+) истощения/);

    return match ? Number(match[1]) : 0;
  }

  private woundAmount(text: string): number {
    const match = text.match(/(\d+) рану/);

    return match ? Number(match[1]) : 0;
  }

  private isSpellEffect(text: string): boolean {
    return text.includes(' бьёт по ') && text.includes('наносит');
  }

  private isHitConnect(text: string): boolean {
    return text.includes('попадает') || text.includes('промахивается');
  }

  private isHitResult(message: ChatMessage): boolean {
    if (this.isSpellEffect(message.content)) return false;

    return (
      message.attachments.some((attachment) => attachment.type === ATTACK_CALC_ATTACHMENT_TYPE) ||
      this.isHitConnect(message.content)
    );
  }

  private isSpellOutcome(text: string): boolean {
    return (
      text.includes('успешно сотворил') ||
      text.includes('успешно сотворяет') ||
      text.includes('не смог сотворить') ||
      text.includes('не справляется с') ||
      text.includes('уходит в молоко') ||
      text.includes('уходит в воздух') ||
      text.includes('Сотворение провалилось')
    );
  }

  private combinedHitSummary(messages: ChatMessage[]): string | null {
    const miss = messages.find((message) => message.content.includes('промахивается'));
    if (miss?.content) return this.compact(miss.content);
    const hit = messages.find((message) => this.isHitConnect(message.content) && !this.isSpellEffect(message.content));
    const effect = messages.find((message) => this.isSpellEffect(message.content));
    const exhaustion = this.exhaustionAmount(hit?.content ?? '') + this.exhaustionAmount(effect?.content ?? '');
    const wound = this.woundAmount(hit?.content ?? '') + this.woundAmount(effect?.content ?? '');
    const connect = hit?.content.match(/^(.*) попадает по (.*?)(?: с \d+ РУ)?(?: и наносит .*?)?!/);
    const fromEffect = effect?.content.match(/^(.*) бьёт по (.*) и наносит /);
    const attacker = connect?.[1] ?? null;
    const defender = connect?.[2] ?? fromEffect?.[2] ?? null;
    if (attacker && defender && exhaustion > 0) {
      const bits = [`${exhaustion} истощения`];
      if (wound > 0) bits.push(`${wound} рану`);

      return `${this.compact(attacker)} попадает по ${this.compact(defender)} и наносит ${bits.join(' и ')}!`;
    }
    if (hit?.content) return this.compact(hit.content);
    if (effect?.content) return this.compact(effect.content);

    return null;
  }

  private unique(values: string[]): string[] {
    return [...new Set(values)];
  }

  private actionSummary(messages: ChatMessage[]): string | null {
    const action = messages.find(
      (message) => message.content.includes(' совершает действие ') || message.content.includes(' выполняет действие '),
    );

    return action?.content ? this.compact(action.content) : null;
  }

  private narrativeSummary(messages: ChatMessage[]): string | null {
    const narrative = messages.find(
      (message) =>
        / наносит [^\n]+ по /.test(message.content) &&
        !this.isHitConnect(message.content) &&
        !this.isSpellEffect(message.content),
    );

    return narrative?.content ? this.compact(narrative.content) : null;
  }

  private hitSummaries(messages: ChatMessage[]): string[] {
    return this.unique(
      messages
        .filter((message) => this.isHitResult(message) && message.content)
        .map((message) => this.compact(message.content)),
    );
  }

  private injurySummaries(messages: ChatMessage[]): string[] {
    return this.unique(
      messages.map((message) => this.injurySummary(message.content)).filter((value): value is string => value !== null),
    );
  }

  private declineSummaries(messages: ChatMessage[], includeClear = false): string[] {
    return this.unique(
      messages
        .map((message) => this.declineSummary(message.content, includeClear))
        .filter((value): value is string => value !== null),
    );
  }

  private deathSummary(text: string): { text: string; died: boolean } | null {
    const died = text.match(/^(.+?) погибает от смертельного увечья\.?$/m);
    if (died) return { text: `Проверка на смерть: ${died[1].trim()} погибает!`, died: true };
    const survived = text.match(/^(.+?) выживает, несмотря на смертельное увечье\.?$/m);
    if (survived) return { text: `Проверка на смерть: ${survived[1].trim()} выживает.`, died: false };
    const check = text.match(/^Проверка на смерть:\s*(смерть|выживает)\.?$/m);
    if (!check) return null;
    if (check[1] === 'смерть') return { text: 'Проверка на смерть: смерть!', died: true };

    return { text: 'Проверка на смерть: выживает.', died: false };
  }

  private deathNotes(messages: ChatMessage[]): { text: string; died: boolean }[] {
    const named: { text: string; died: boolean }[] = [];
    const generic: { text: string; died: boolean }[] = [];
    for (const message of messages) {
      const note = this.deathSummary(message.content);
      if (!note) continue;
      if (message.content.trimStart().startsWith('Проверка на смерть:')) generic.push(note);
      else named.push(note);
    }
    const chosen = named.length > 0 ? named : generic;
    const seen = new Set<string>();

    return chosen.filter((note) => {
      if (seen.has(note.text)) return false;
      seen.add(note.text);

      return true;
    });
  }

  private collectDeathNotes(
    acc: Map<string, CombatChatFoldGroup>,
    id: string,
    memo: Map<string, { text: string; died: boolean }[]>,
  ): { text: string; died: boolean }[] {
    const cached = memo.get(id);
    if (cached) return cached;
    const group = acc.get(id);
    const notes = group ? this.deathNotes(group.messages) : [];
    if (group) {
      for (const child of acc.values()) {
        if (child.parentId !== id) continue;
        for (const note of this.collectDeathNotes(acc, child.id, memo)) {
          if (!notes.some((existing) => existing.text === note.text)) notes.push(note);
        }
      }
    }
    memo.set(id, notes);

    return notes;
  }

  private spellFoldSummary(messages: ChatMessage[], deathNotes: { text: string; died: boolean }[]): string {
    const bits: string[] = [];
    const declaration = messages.find((message) => message.content.includes('требует касания'));
    const begin =
      declaration ??
      messages.find(
        (message) => message.content.includes(' сотворяет ') || message.content.includes(' творит заклинание '),
      );
    if (begin?.content) bits.push(this.compact(begin.content));
    const applied = messages.find((message) => message.content.includes(' применяет '));
    if (applied?.content) bits.push(this.compact(applied.content));
    const sustain = messages.find(
      (message) => message.content.includes(' поддерживает ') || message.content.includes(' продолжает поддерживать '),
    );
    if (sustain?.content) bits.push(this.compact(sustain.content));
    const outcome = messages.find((message) => this.isSpellOutcome(message.content));
    if (outcome?.content) bits.push(this.compact(outcome.content));
    const effect = messages.find(
      (message) => this.isSpellEffect(message.content) || message.content.includes('поражает'),
    );
    if (effect?.content) bits.push(this.compact(effect.content));
    bits.push(...this.injurySummaries(messages));
    bits.push(...this.declineSummaries(messages));
    bits.push(...deathNotes.map((note) => note.text));

    if (bits.length > 0) return this.unique(bits).join(' ');
    const first = messages.find((message) => message.content !== '');

    return first?.content ? this.compact(first.content) : 'Заклинание';
  }

  attackFoldSummary(messages: ChatMessage[], deathNotes: { text: string; died: boolean }[] = []): string {
    const joined = messages.map((message) => message.content).join('\n');
    const spell = messages.find((message) => this.isSpellOutcome(message.content));
    const hasSpell = Boolean(spell) || messages.some((message) => this.isSpellEffect(message.content));
    const bits: string[] = [];
    const action = this.actionSummary(messages);
    if (action) bits.push(action);
    const narrative = this.narrativeSummary(messages);
    if (narrative) bits.push(narrative);
    if (spell?.content) bits.push(this.compact(spell.content));
    const hits = this.hitSummaries(messages);
    const wide = hits.length > 1;
    if (hasSpell) {
      const hit = this.combinedHitSummary(messages);
      if (hit) bits.push(hit);
    } else {
      bits.push(...hits);
    }
    bits.push(...this.injurySummaries(messages));
    bits.push(...this.declineSummaries(messages, wide));
    const rush = this.rushSummary(joined);
    if (rush) bits.push(rush);
    bits.push(...deathNotes.map((note) => note.text));
    if (bits.length === 0) return 'Атака';

    return this.unique(bits).join(' ');
  }

  private checkFoldSummary(messages: ChatMessage[]): string {
    const outcome = [...messages].reverse().find((message) => {
      const text = message.content;

      return (
        text.includes(' преуспел в проверке ') ||
        text.includes(' провалил проверку ') ||
        text.includes(' закончилась ничьей') ||
        text.includes('Никто не преуспел в проверке') ||
        text.includes(' отклоняет проверку ') ||
        text.includes(' отменяет проверку ')
      );
    });
    if (outcome?.content) return this.compact(outcome.content);
    const declaration = messages.find((message) => message.content.includes(' проверк'));

    return declaration?.content ? this.compact(declaration.content) : 'Проверка';
  }

  private initiativeFoldSummary(messages: ChatMessage[]): string {
    const order = [...messages].reverse().find((message) => message.content.includes('Порядок инициативы'));
    if (order?.content) return order.content.replace(/\s+/g, ' ').trim();
    const titled = messages.find((message) => message.content.includes('Проверка на инициативу'));
    if (titled?.content) return titled.content.replace(/\s+/g, ' ').trim();

    return 'Проверка на инициативу';
  }

  private foldSummary(
    kind: string,
    header: ChatMessage | undefined,
    body: ChatMessage[],
    deathNotes: { text: string; died: boolean }[],
  ): string {
    if (kind === COMBAT_CHAT_SPELL) return this.spellFoldSummary(body, deathNotes);
    if (kind === COMBAT_CHAT_ATTACK) return this.attackFoldSummary(header ? [header, ...body] : body, deathNotes);
    if (kind === COMBAT_CHAT_CHECK) return this.checkFoldSummary(header ? [header, ...body] : body);
    if (kind === COMBAT_CHAT_INITIATIVE) return this.initiativeFoldSummary(header ? [header, ...body] : body);
    const base = header?.content ? this.compact(header.content) : '';
    const fallback = kind === COMBAT_CHAT_TURN ? 'Ход' : kind === COMBAT_CHAT_ROUND ? 'Раунд' : 'Свёртка';
    const deathText = deathNotes.map((note) => note.text).join(' ');
    if (base === '') return deathText === '' ? fallback : deathText;
    if (deathText === '') return base;

    return `${base} — ${deathText}`;
  }

  private groupFirstId(group: CombatChatFoldGroup): number {
    return group.messages.reduce((first, message) => Math.min(first, message.id), Number.POSITIVE_INFINITY);
  }

  private attachOrphanAttacks(acc: Map<string, CombatChatFoldGroup>): void {
    const groups = [...acc.values()].sort((left, right) => this.groupFirstId(left) - this.groupFirstId(right));
    for (const group of groups) {
      if (group.kind !== COMBAT_CHAT_ATTACK) continue;
      if (group.parentId && acc.has(group.parentId)) continue;
      const first = this.groupFirstId(group);
      const parent = [...groups]
        .reverse()
        .find(
          (candidate) =>
            candidate.id !== group.id &&
            [COMBAT_CHAT_TURN, COMBAT_CHAT_ROUND, COMBAT_CHAT_BATTLE, COMBAT_CHAT_SESSION].includes(candidate.kind) &&
            this.groupFirstId(candidate) < first,
        );
      if (parent) group.parentId = parent.id;
    }
  }

  private isBlockKind(kind: string): boolean {
    return (
      kind === COMBAT_CHAT_ATTACK ||
      kind === COMBAT_CHAT_SPELL ||
      kind === COMBAT_CHAT_CHECK ||
      kind === COMBAT_CHAT_INITIATIVE
    );
  }

  private toNode(
    acc: Map<string, CombatChatFoldGroup>,
    group: CombatChatFoldGroup,
    deathByGroup: Map<string, { text: string; died: boolean }[]>,
  ): ChatFoldNode {
    const header =
      group.kind === COMBAT_CHAT_ATTACK || group.kind === COMBAT_CHAT_SPELL || group.kind === COMBAT_CHAT_INITIATIVE
        ? undefined
        : group.messages.find((message) => message.kind != null);
    const body = header ? group.messages.filter((message) => message.id !== header.id) : group.messages;
    const childGroups = [...acc.values()].filter((candidate) => candidate.parentId === group.id);
    const children: ChatFoldChild[] = [
      ...body.map((message) => ({ type: 'message' as const, message })),
      ...childGroups.map((child) => ({ type: 'fold' as const, fold: this.toNode(acc, child, deathByGroup) })),
    ].sort((left, right) => this.firstChildId(left) - this.firstChildId(right));
    const messageIds = [
      ...new Set([
        ...group.messages.map((message) => message.id),
        ...children.flatMap((child) => (child.type === 'fold' ? child.fold.messageIds : [child.message.id])),
      ]),
    ];
    const block = this.isBlockKind(group.kind);
    const deathNotes = deathByGroup.get(group.id) ?? [];
    let tone: ChatFoldNode['tone'] =
      group.kind === COMBAT_CHAT_ROUND || group.kind === COMBAT_CHAT_SESSION ? 'highlighted' : 'default';
    if (deathNotes.length > 0) tone = 'highlighted';
    if (deathNotes.some((note) => note.died)) tone = 'danger';

    return {
      id: group.id,
      kind: group.kind,
      summary: this.foldSummary(group.kind, header, body, deathNotes),
      chrome: block ? 'end' : 'start',
      tone,
      variant: block ? 'block' : 'divider',
      children,
      messageIds,
    };
  }

  buildCombatChatFolds(messages: ChatMessage[]): ChatFoldChild[] {
    const acc = new Map<string, CombatChatFoldGroup>();
    const unthreaded: ChatMessage[] = [];
    for (const message of messages) {
      const thread = message.thread;
      if (!thread) {
        unthreaded.push(message);
        continue;
      }
      let group = acc.get(thread.id);
      if (!group) {
        group = { id: thread.id, kind: thread.kind, parentId: thread.parentId, messages: [] };
        acc.set(thread.id, group);
      }
      group.messages.push(message);
    }
    this.attachOrphanAttacks(acc);
    for (const group of [...acc.values()]) {
      if (!group.parentId || acc.has(group.parentId)) continue;
      acc.set(group.parentId, {
        id: group.parentId,
        kind: this.parentKindOf(group.kind),
        messages: [],
      });
    }
    const deathByGroup = new Map<string, { text: string; died: boolean }[]>();
    for (const group of acc.values()) {
      this.collectDeathNotes(acc, group.id, deathByGroup);
    }
    const roots = [...acc.values()].filter((group) => !group.parentId || !acc.has(group.parentId));
    const mixed: ChatFoldChild[] = [
      ...unthreaded.map((message) => ({ type: 'message' as const, message })),
      ...roots.map((group) => ({ type: 'fold' as const, fold: this.toNode(acc, group, deathByGroup) })),
    ];

    return mixed.sort((left, right) => this.firstChildId(left) - this.firstChildId(right));
  }
}
