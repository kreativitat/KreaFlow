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
vm.runInNewContext(fs.readFileSync(require.resolve('../scripts/vacation_monthly.js'), 'utf8'), {
    Intl, document: { documentElement: { lang: 'pt-PT' }, getElementById: id => id === 'vacations-monthly-print-order' ? printOrder : null,
        querySelector: () => table, addEventListener: (_, callback) => callback(), fonts: { ready: Promise.resolve() } },
    window: { matchMedia: () => ({ matches: false, addEventListener() {} }) },
    ResizeObserver: class { observe() {} }
});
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
console.log('All six column directions, default dates and month boundaries passed');
