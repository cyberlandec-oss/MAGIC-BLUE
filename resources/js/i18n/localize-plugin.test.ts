import { describe, expect, it } from 'vitest';

import { localize } from '../../../localize-plugin';
import spanish from './es.json';

const run = (code: string, dictionary: Record<string, string> = spanish) =>
    localize(code, 'x.tsx', { dictionary, brand: 'Mi Marca' }) ?? code;

describe('localize', () => {
    it('translates markup, visible attributes and literals', () => {
        expect(run('const a = <p>Cancel</p>;')).toBe(
            'const a = <p>Cancelar</p>;',
        );
        expect(run('const a = <i title="Cancel" id="Cancel" />;')).toBe(
            'const a = <i title={"Cancelar"} id="Cancel" />;',
        );
        expect(run("toast('Invitation sent');")).toBe(
            'toast("Invitación enviada");',
        );
    });

    it('keeps the spacing and line count around wrapped text', () => {
        const code = 'const a = (\n<p>\n  Not\n  found <b /> x\n</p>);';
        const result = run(code, { 'Not found': 'No existe' });

        expect(result).toContain('No\nexiste <');
        expect(result.split('\n')).toHaveLength(code.split('\n').length);
    });

    it('lets a translation reorder its interpolations', () => {
        expect(
            run('f(`${a ? "Cancel" : b} of ${c}`);', {
                ...spanish,
                '{0} of {1}': '{1}: {0}',
            }),
        ).toBe('f(`${c}: ${a ? "Cancelar" : b}`);');
    });

    it('matches markup text that contains entities', () => {
        expect(run('const a = <p>X &amp; Y</p>;', { 'X & Y': 'X y Y' })).toBe(
            'const a = <p>X y Y</p>;',
        );
    });

    it('leaves identifiers alone', () => {
        for (const code of [
            "import x from 'Cancel';",
            "if (a === 'Cancel') {}",
            "const a = { 'Cancel': 1 };",
            "type A = 'Cancel';",
            "http[liked ? 'delete' : 'post'](url);",
            "const a = <A mode={b ? 'post' : 'day'} />;",
        ]) {
            expect(run(code)).toBe(code);
        }
    });

    it('translates lone lowercase words only where they are rendered', () => {
        expect(run("const a = <p>{n === 1 ? 'post' : 'posts'}</p>;")).toBe(
            'const a = <p>{n === 1 ? "publicación" : "publicaciones"}</p>;',
        );
    });

    it('replaces the upstream brand but not its identifiers', () => {
        expect(run("f('Open in Shoutrrr', 'shoutrrr:key');")).toBe(
            'f("Abrir en Mi Marca", \'shoutrrr:key\');',
        );
    });
});

describe('Spanish dictionary', () => {
    const placeholders = (text: string) =>
        (text.match(/\{\d+\}/g) ?? []).toSorted();

    it.each(Object.entries(spanish))('%s', (english, translation) => {
        expect(placeholders(translation)).toEqual(placeholders(english));
        // These would be parsed as markup when placed back into JSX.
        expect(translation.replace(/\{\d+\}/g, '')).not.toMatch(/[<>{}]/);
    });
});
