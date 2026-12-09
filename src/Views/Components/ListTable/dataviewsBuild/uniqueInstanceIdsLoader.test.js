const fs = require('fs');
const path = require('path');
const uniqueInstanceIdsLoader = require('./uniqueInstanceIdsLoader');

const bundle = path.resolve(process.cwd(), 'node_modules/@wordpress/dataviews/build-wp/index.js');

describe('uniqueInstanceIdsLoader', () => {
    it('marks the ids made by the installed DataViews build', () => {
        const source = fs.readFileSync(bundle, 'utf8');

        expect(uniqueInstanceIdsLoader(source)).toContain('const id = `dv${createId(object)}`;');
    });

    it('fails when the code it changes is not there', () => {
        expect(() => uniqueInstanceIdsLoader('const id = 1;')).toThrow('found it 0 times');
    });
});
