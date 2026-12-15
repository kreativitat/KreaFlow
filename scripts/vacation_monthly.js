/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('vacations-monthly-year')?.addEventListener('change', () => {
        document.getElementById('vacations-monthly-filter').requestSubmit();
    });
    const table = document.querySelector('.kf-vacation-monthly-table');
    if (!table) return;
    const rows = [...table.querySelectorAll('.kf-vacation-monthly-period')];
    const sizeRows = () => {
        table.style.removeProperty('--kf-vacation-row-height');
        if (window.matchMedia('(max-width: 767px)').matches || !rows.length) return;
        const height = Math.ceil(Math.max(...rows.map(row => row.getBoundingClientRect().height)));
        table.style.setProperty('--kf-vacation-row-height', `${height}px`);
    };
    window.matchMedia('(max-width: 767px)').addEventListener('change', sizeRows);
    sizeRows();
    let width = table.getBoundingClientRect().width;
    new ResizeObserver(() => {
        const nextWidth = table.getBoundingClientRect().width;
        if (nextWidth !== width) { width = nextWidth; sizeRows(); }
    }).observe(table);
    document.fonts.ready.then(sizeRows);
});
