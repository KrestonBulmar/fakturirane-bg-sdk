import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const root = new URL('..', import.meta.url);
const read = (path: string) => readFileSync(new URL(path, root), 'utf8');
const normalize = (code: string) =>
    code
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '')
        .join('\n');

const blocks = [...read('README.md').matchAll(/^```ts\n([\s\S]*?)^```/gm)].map(
    (match) => match[1] ?? '',
);

describe('README examples', () => {
    it('has TypeScript examples', () => {
        expect(blocks.length).toBeGreaterThanOrEqual(10);
    });

    it.each(blocks)('is type-checked in examples/usage.ts: %#', (block) => {
        expect(normalize(read('examples/usage.ts'))).toContain(
            normalize(block),
        );
    });
});
