import { formatDate, formatScore } from '@/lib/format';
import { t } from '@/lib/i18n';

/** Règle de déblocage telle qu'elle est enregistrée (voir RuleParser côté serveur). */
export type Rule =
    | { all: Rule[] }
    | { any: Rule[] }
    | { not: Rule }
    | { lesson_completed: string }
    | { score_at_least: { evaluation: number; min: number } }
    | { date_reached: string };

export type RuleReferences = {
    lessons: { key: string; title: string; module: string }[];
    evaluations: { id: number; title: string; kind: string }[];
};

/** Forme modifiable : des groupes et des lignes, dont certaines encore incomplètes. */
export type RuleGroupNode = { id: number; kind: 'group'; operator: 'all' | 'any'; items: RuleItemNode[] };
export type RuleLeafNode =
    | { id: number; kind: 'lesson_completed'; lesson: string }
    | { id: number; kind: 'score_at_least'; evaluation: number | ''; min: number }
    | { id: number; kind: 'date_reached'; date: string }
    | { id: number; kind: 'raw'; rule: Rule };
export type RuleItemNode = RuleGroupNode | RuleLeafNode;

let nextId = 1;
export const newGroup = (operator: 'all' | 'any' = 'all', items: RuleItemNode[] = []): RuleGroupNode => ({
    id: nextId++,
    kind: 'group',
    operator,
    items,
});
export const newLeaf = (kind: 'lesson_completed' | 'score_at_least' | 'date_reached'): RuleLeafNode =>
    kind === 'lesson_completed'
        ? { id: nextId++, kind, lesson: '' }
        : kind === 'score_at_least'
          ? { id: nextId++, kind, evaluation: '', min: 10 }
          : { id: nextId++, kind, date: '' };

function toNode(rule: Rule): RuleItemNode {
    if ('all' in rule) {
        return newGroup('all', rule.all.map(toNode));
    }

    if ('any' in rule) {
        return newGroup('any', rule.any.map(toNode));
    }

    if ('lesson_completed' in rule) {
        return { id: nextId++, kind: 'lesson_completed', lesson: rule.lesson_completed };
    }

    if ('score_at_least' in rule) {
        return { id: nextId++, kind: 'score_at_least', ...rule.score_at_least };
    }

    if ('date_reached' in rule) {
        return { id: nextId++, kind: 'date_reached', date: rule.date_reached.slice(0, 10) };
    }

    return { id: nextId++, kind: 'raw', rule };
}

export function parseRule(rule: Rule | null): RuleGroupNode {
    const node = rule === null ? newGroup() : toNode(rule);

    return node.kind === 'group' ? node : newGroup('all', [node]);
}

/** Une ligne incomplète est ignorée ; un groupe d'une seule condition se réduit à elle. */
export function serializeRule(node: RuleItemNode): Rule | null {
    switch (node.kind) {
        case 'group': {
            const rules = node.items.map(serializeRule).filter((rule) => rule !== null);

            return rules.length === 0
                ? null
                : rules.length === 1
                  ? rules[0]
                  : node.operator === 'all'
                    ? { all: rules }
                    : { any: rules };
        }
        case 'lesson_completed':
            return node.lesson ? { lesson_completed: node.lesson } : null;
        case 'score_at_least':
            return node.evaluation ? { score_at_least: { evaluation: node.evaluation, min: node.min } } : null;
        case 'date_reached':
            return node.date ? { date_reached: node.date } : null;
        case 'raw':
            return node.rule;
    }
}

/** La règle écrite en une ligne, avec des parenthèses : A et (B ou C). */
export function describeRule(rule: Rule, references: RuleReferences, isNested = false): string {
    if ('all' in rule || 'any' in rule) {
        const [rules, word] = 'all' in rule ? [rule.all, t('et')] : [rule.any, t('ou')];
        const text = rules.map((child) => describeRule(child, references, true)).join(` ${word} `);

        return isNested && rules.length > 1 ? `(${text})` : text;
    }

    if ('not' in rule) {
        return `${t('sauf si')} ${describeRule(rule.not, references, true)}`;
    }

    if ('lesson_completed' in rule) {
        return t('« :lesson » terminée', {
            lesson: references.lessons.find((l) => l.key === rule.lesson_completed)?.title ?? t('leçon supprimée'),
        });
    }

    if ('score_at_least' in rule) {
        const { evaluation, min } = rule.score_at_least;

        return t('« :evaluation » à :min/20 ou plus', {
            evaluation: references.evaluations.find((e) => e.id === evaluation)?.title ?? t('évaluation supprimée'),
            min: formatScore(min),
        });
    }

    return t('à partir du :date', { date: formatDate(rule.date_reached) });
}
