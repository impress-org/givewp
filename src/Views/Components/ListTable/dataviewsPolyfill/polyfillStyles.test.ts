import {readFileSync} from 'fs';
import {join} from 'path';
import * as sass from 'sass';

const partial = readFileSync(join(__dirname, '_polyfill.scss'), 'utf8');
const css = sass
    .compileString(partial)
    .css.replace(/\/\*[\s\S]*?\*\//g, '');

const rules = Object.fromEntries(
    [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, selector, body]) => [
        selector.trim().replace(/\s+/g, ' ').replace('.givewp-list-table .dataviews-view-table', ''),
        body.trim(),
    ])
);

describe('DataViews polyfill styles', () => {
    it('shares the free width between the columns', () => {
        expect(rules[' col.dataviews-view-table__col-first-data']).toBe('width: 8%;');
        expect(rules[' col.dataviews-view-table__col-checkbox']).toBe('width: 0.1%;');
    });
});
