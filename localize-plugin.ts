import { parseAst, type Plugin } from 'vite';

/**
 * Build-time localisation of the interface.
 *
 * Source files (and their tests) stay in English so upstream changes keep
 * merging cleanly; this plugin swaps the visible text for its entry in
 * `resources/js/i18n/<locale>.json` while bundling. Dictionary keys are the
 * English text with collapsed whitespace and `{0}`, `{1}`… for interpolations.
 * Text without an entry stays in English.
 */
export type Dictionary = Record<string, string>;

export interface LocalizeOptions {
    dictionary: Dictionary;
    /** Shown wherever the source says "Shoutrrr". */
    brand: string;
}

interface Node {
    type: string;
    start: number;
    end: number;
    [key: string]: unknown;
}

interface Edit {
    start: number;
    end: number;
    text: string;
}

/** JSX attributes whose value a person can read; any other one is code. */
const VISIBLE_ATTRIBUTE =
    /^(title|placeholder|separator|alt|label|description|tooltip|heading|message|text|hint|summary|caption|header|detail|note|aria-label|aria-description|aria-roledescription|[a-z]+(Label|Text|Title|Description|Message|Placeholder))$/;

const UPSTREAM_BRAND = /\bShoutrrr\b/g;

function isNode(value: unknown): value is Node {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as Node).type === 'string'
    );
}

/** Positions where a string is an identifier for the program, not text. */
function isCodeString(node: Node, parent: Node | null, key: string): boolean {
    if (!parent) {
        return true;
    }

    switch (parent.type) {
        case 'BinaryExpression':
        case 'SwitchCase':
        case 'ExpressionStatement':
        case 'ImportDeclaration':
        case 'ImportExpression':
        case 'ExportAllDeclaration':
        case 'ExportNamedDeclaration':
        case 'ImportSpecifier':
        case 'ExportSpecifier':
            return true;
        case 'Property':
            return key === 'key';
        case 'MemberExpression':
            return key === 'property';
        case 'JSXAttribute': {
            const name = parent.name as Node;

            return (
                name.type !== 'JSXIdentifier' ||
                !VISIBLE_ATTRIBUTE.test(name.name as string)
            );
        }
        default:
            return parent.type.startsWith('TS') && node.type === 'Literal'
                ? !/^TS(As|Satisfies|NonNull)/.test(parent.type)
                : false;
    }
}

/**
 * A lone lowercase word ("post", "auto") is as likely to be an identifier as
 * text, so it only counts as text where the result is rendered.
 */
const AMBIGUOUS_WORD = /^[a-z]+$/;

/** Whether what sits under `key` of `node` ends up on screen. */
function isRendered(node: Node, key: string, current: boolean): boolean {
    switch (node.type) {
        case 'JSXElement':
        case 'JSXFragment':
            return key === 'children';
        case 'JSXAttribute':
            return VISIBLE_ATTRIBUTE.test((node.name as Node).name as string);
        case 'Property':
            return (node.key as Node).name === 'label' && key === 'value';
        case 'ConditionalExpression':
            return current && key !== 'test';
        case 'LogicalExpression':
        case 'JSXExpressionContainer':
        case 'TemplateLiteral':
        case 'ParenthesizedExpression':
            return current;
        default:
            return false;
    }
}

function collapse(text: string): string {
    return text.replace(/\s+/g, ' ').trim();
}

const ENTITIES: Record<string, string> = {
    amp: '&',
    apos: "'",
    quot: '"',
    hellip: '…',
    rarr: '→',
    rsquo: '’',
};

/** The parser hands JSX text over with its entities still encoded. */
function decodeEntities(text: string): string {
    return text.replace(
        /&([a-z]+);/g,
        (entity, name: string) => ENTITIES[name] ?? entity,
    );
}

export function localize(
    code: string,
    id: string,
    { dictionary, brand }: LocalizeOptions,
): string | null {
    const translate = (text: string): string | null => {
        const entry = Object.hasOwn(dictionary, text) ? dictionary[text] : text;
        const result = entry.replace(UPSTREAM_BRAND, () => brand);

        return result === text ? null : result;
    };

    const edits: Edit[] = [];

    const visit = (
        node: Node,
        parent: Node | null,
        key: string,
        rendered: boolean,
    ): void => {
        if (node.type === 'JSXText') {
            const raw = code.slice(node.start, node.end);
            const text = collapse(decodeEntities(node.value as string));
            const translated = text === '' ? null : translate(text);

            if (translated !== null) {
                const lead = /^\s*/.exec(raw)![0];
                const trail = /\s*$/.exec(raw)![0];
                // Keep the line count so stack traces still point at the
                // source. JSX reads a line break between words as one space;
                // next to the surrounding tags it would swallow the space.
                const inner = raw.slice(lead.length, raw.length - trail.length);
                const lostLines = inner.split('\n').length - 1;
                const body =
                    lostLines > 0
                        ? translated.replace(' ', '\n'.repeat(lostLines))
                        : translated;

                edits.push({
                    start: node.start,
                    end: node.end,
                    text: lead + body + trail,
                });
            }
        } else if (node.type === 'Literal' && typeof node.value === 'string') {
            const text = collapse(node.value);
            const translated =
                isCodeString(node, parent, key) ||
                (!rendered && AMBIGUOUS_WORD.test(text))
                    ? null
                    : translate(text);

            if (translated !== null) {
                edits.push({
                    start: node.start,
                    end: node.end,
                    text:
                        parent?.type === 'JSXAttribute'
                            ? `{${JSON.stringify(translated)}}`
                            : JSON.stringify(translated),
                });
            }
        } else if (
            node.type === 'TemplateLiteral' &&
            parent?.type !== 'TaggedTemplateExpression'
        ) {
            const quasis = node.quasis as Node[];
            const expressions = node.expressions as Node[];
            const text = quasis
                .map((quasi, index) => {
                    const { cooked } = quasi.value as { cooked: string };

                    return (
                        cooked +
                        (index < expressions.length ? `{${index}}` : '')
                    );
                })
                .join('');
            const translated = translate(collapse(text));

            if (translated !== null) {
                // Expressions may move, so localise each one on its own first.
                const parts = expressions.map((expression) => {
                    const from = edits.length;
                    visit(expression, node, 'expressions', rendered);

                    return applyEdits(
                        code.slice(expression.start, expression.end),
                        edits.splice(from),
                        expression.start,
                    );
                });
                const body = translated
                    .replace(/[\\`]|\$(?=\{)/g, '\\$&')
                    .replace(
                        /\{(\d+)\}/g,
                        (_, index: string) => `\${${parts[Number(index)]}}`,
                    );

                edits.push({
                    start: node.start,
                    end: node.end,
                    text: `\`${body}\``,
                });

                return;
            }
        }

        for (const [childKey, child] of Object.entries(node)) {
            if (Array.isArray(child)) {
                for (const item of child) {
                    if (isNode(item)) {
                        visit(
                            item,
                            node,
                            childKey,
                            isRendered(node, childKey, rendered),
                        );
                    }
                }
            } else if (isNode(child)) {
                visit(
                    child,
                    node,
                    childKey,
                    isRendered(node, childKey, rendered),
                );
            }
        }
    };

    visit(
        parseAst(code, {
            lang: id.endsWith('x') ? 'tsx' : 'ts',
        }) as unknown as Node,
        null,
        '',
        false,
    );

    return edits.length === 0 ? null : applyEdits(code, edits, 0);
}

function applyEdits(code: string, edits: Edit[], offset: number): string {
    let result = '';
    let position = 0;

    for (const edit of edits.toSorted((a, b) => a.start - b.start)) {
        result += code.slice(position, edit.start - offset) + edit.text;
        position = edit.end - offset;
    }

    return result + code.slice(position);
}

export function localizePlugin(options: LocalizeOptions): Plugin {
    return {
        name: 'localize-interface',
        enforce: 'pre',
        transform(code, id) {
            const [file] = id.split('?');

            if (
                !/\/resources\/js\/.+\.tsx?$/.test(file) ||
                /\/resources\/js\/(actions|routes|wayfinder|types)\//.test(file)
            ) {
                return null;
            }

            const localized = localize(code, file, options);

            return localized === null ? null : { code: localized, map: null };
        },
    };
}
