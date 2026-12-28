/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const body = { rows: [] };
const printOrder = { value: '{}' };
function row(values) {
    return {
        cells: values?.map((value, i) => ({ dataset: i ? { sort: String(value) } : {}, textContent: String(value) })),
        classList: { contains: name => !values && name === 'kf-vacation-monthly-month' },
        get previousElementSibling() { return body.rows[body.rows.indexOf(this) - 1]; },
        after(other) {
            body.rows.splice(body.rows.indexOf(other), 1);
            body.rows.splice(body.rows.indexOf(this) + 1, 0, other);
        },
        getBoundingClientRect: () => ({ height: 30 })
    };
}
const january = row(), february = row();
january.dataset = { month: '1' }; february.dataset = { month: '2' };
const a = row(['Zoe', 10, '2026-01-02', '2026-01-09', 2.5, 8]);
const b = row(['Ana', 2, '2026-01-01', '2026-01-03', 1, 3]);
const c = row(['Ben', 3, '2026-02-01', '2026-02-02', 2, 2]);
body.rows = [january, a, b, february, c];
const headers = Array.from({ length: 6 }, () => ({
    querySelector() { return { addEventListener: (_, handler) => { this.click = handler; } }; },
    setAttribute(_, value) { this.sort = value; }, removeAttribute() { delete this.sort; }
}));
const table = {
    tBodies: [body], style: { removeProperty() {}, setProperty() {} },
    querySelectorAll: selector => selector === 'thead th' ? headers : [a, b, c],
    getBoundingClientRect: () => ({ width: 1000 })
};
const columnInput = { value: '2' }, directionInput = { value: 'asc' };
let currentUrl;
function boot(href = 'https://example.invalid/report.php?year=2026&idmenu=7#report', empty = false) {
    currentUrl = href;
    vm.runInNewContext(fs.readFileSync(require.resolve('../scripts/vacation_monthly.js'), 'utf8'), {
        Intl, URL, document: { documentElement: { lang: 'pt-PT' }, getElementById: id => ({
            'vacations-monthly-print-order': printOrder,
            'vacations-monthly-sort-column': columnInput,
            'vacations-monthly-sort-direction': directionInput
        }[id] ?? null),
            querySelector: () => empty ? null : table, addEventListener: (_, callback) => callback(), fonts: { ready: Promise.resolve() } },
        window: { location: { href }, history: { state: { retained: true }, replaceState(state, title, url) {
            assert.equal(state.retained, true); currentUrl = url;
        } }, matchMedia: () => ({ matches: false, addEventListener() {} }) },
        ResizeObserver: class { observe() {} }
    });
}
boot();
assert.deepEqual(body.rows, [january, b, a, february, c]);
assert.equal(headers[2].sort, 'ascending');
assert.deepEqual(JSON.parse(printOrder.value), { 1: [2, 10], 2: [3] });
for (let column = 0; column < 6; column++) {
    headers[column].click();
    assert.deepEqual(body.rows, [january, b, a, february, c], `Column ${column} ascending`);
    headers[column].click();
    assert.deepEqual(JSON.parse(printOrder.value), { 1: [10, 2], 2: [3] }, `Column ${column} print order`);
    assert.deepEqual(body.rows, [january, a, b, february, c], `Column ${column} descending`);
}
assert.equal(columnInput.value, '5');
assert.equal(directionInput.value, 'desc');
assert.equal(new URL(currentUrl).searchParams.get('idmenu'), '7');
assert.equal(new URL(currentUrl).hash, '#report');
boot(currentUrl);
assert.equal(headers[5].sort, 'descending', 'Refresh restores selected column/direction');
const emptyYear = new URL(currentUrl);
emptyYear.searchParams.set('year', '2027');
boot(emptyYear.href, true);
assert.equal(columnInput.value, '5');
assert.equal(directionInput.value, 'desc', 'Empty year keeps filter state');
emptyYear.searchParams.set('year', '2026');
boot(emptyYear.href);
assert.equal(headers[5].sort, 'descending', 'Returning from empty year restores sort');
for (const query of ['sort_column=99&sort_direction=oops', 'sort_column=-1', 'sort_column=2.5', 'sort_column=']) {
    boot(`https://example.invalid/report.php?${query}`);
    assert.equal(headers[2].sort, 'ascending', 'Invalid query uses default');
}
console.log('Sorting, PDF order, refresh, year/empty-year persistence and invalid parameters passed');
