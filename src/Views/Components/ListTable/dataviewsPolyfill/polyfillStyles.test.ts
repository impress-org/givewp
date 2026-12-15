import {readFileSync} from 'fs';
import {join} from 'path';
import * as sass from 'sass';

const partial = readFileSync(join(__dirname, '_polyfill.scss'), 'utf8');
const css = sass
    .compileString(partial)
    .css.replace(/\/\*[\s\S]*?\*\//g, '');

const rules = Object.fromEntries(
    [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, selector, body]) => [
        selector.trim().replace(/\s+/g, ' ').replaceAll('.givewp-list-table .dataviews-view-table', ''),
        body.trim(),
    ])
);

describe('DataViews polyfill styles', () => {
    it('shares the free width between the columns', () => {
        const table = '.dataviews-view-table.dataviews-view-table';
        expect(rules[`${table} col.dataviews-view-table__col-first-data`]).toBe('width: 8%;');
        expect(rules[`${table} col.dataviews-view-table__col-scroll-fade, ${table} col.dataviews-view-table__col-checkbox`]).toBe('width: 0.1%;');
    });
});
