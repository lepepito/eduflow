/** Morceaux d'un énoncé : texte, `code`, blocs ```, formules $…$ et trous [[1]]. */
export type StatementPart = { type: 'text' | 'code' | 'block' | 'math' | 'blank'; value: string };

const PATTERN = /```\n?([\s\S]+?)\n?```|`([^`]+)`|\$([^$\n]+)\$|\[\[(\w+)\]\]/g;

export function parseStatement(statement: string): StatementPart[] {
    const parts: StatementPart[] = [];
    let last = 0;

    for (const match of statement.matchAll(PATTERN)) {
        if (match.index > last) {
            parts.push({ type: 'text', value: statement.slice(last, match.index) });
        }

        const [, block, code, math, blank] = match;
        parts.push(
            block !== undefined
                ? { type: 'block', value: block }
                : code !== undefined
                  ? { type: 'code', value: code }
                  : math !== undefined
                    ? { type: 'math', value: math }
                    : { type: 'blank', value: blank },
        );
        last = match.index + match[0].length;
    }

    if (last < statement.length) {
        parts.push({ type: 'text', value: statement.slice(last) });
    }

    return parts;
}

/** Même tolérance que la correction automatique : majuscules, accents et espaces ne comptent pas. */
export function normalizeAnswer(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}
