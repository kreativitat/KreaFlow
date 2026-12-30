/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('vacations-monthly-year')?.addEventListener('change', () => {
        document.getElementById('vacations-monthly-filter').requestSubmit();
    });
    const url = new URL(window.location.href);
    const requestedColumn = url.searchParams.get('sort_column');
    let sortColumn = /^[0-5]$/.test(requestedColumn ?? '') ? Number(requestedColumn) : 2;
    let sortDirection = url.searchParams.get('sort_direction') === 'desc' ? -1 : 1;
    const rememberSort = () => {
        const columnInput = document.getElementById('vacations-monthly-sort-column');
        const directionInput = document.getElementById('vacations-monthly-sort-direction');
        if (columnInput) columnInput.value = String(sortColumn);
        if (directionInput) directionInput.value = sortDirection === 1 ? 'asc' : 'desc';
        url.searchParams.set('sort_column', String(sortColumn));
        url.searchParams.set('sort_direction', sortDirection === 1 ? 'asc' : 'desc');
        window.history.replaceState(window.history.state, '', url.href);
    };
    // Preserve the choice through empty years too, where there are no table headers.
    rememberSort();
    const table = document.querySelector('.kf-vacation-monthly-table');
    if (!table) return;
    const rows = [...table.querySelectorAll('.kf-vacation-monthly-period')];
    const headers = [...table.querySelectorAll('thead th')];
    const collator = new Intl.Collator(document.documentElement.lang || 'pt-PT', { numeric: true, sensitivity: 'base' });
    const sortRows = () => {
        let month = null;
        const groups = [];
        [...table.tBodies[0].rows].forEach(row => {
            if (row.classList.contains('kf-vacation-monthly-month')) {
                month = [];
                groups.push(month);
            } else if (month) {
                month.push(row);
            }
        });
        groups.forEach(group => {
            const heading = group[0]?.previousElementSibling;
            group.sort((left, right) => {
                const a = left.cells[sortColumn];
                const b = right.cells[sortColumn];
                const av = a.dataset.sort ?? a.textContent.trim();
                const bv = b.dataset.sort ?? b.textContent.trim();
                const order = [1, 4, 5].includes(sortColumn) ? Number(av) - Number(bv) : collator.compare(av, bv);
                return order * sortDirection;
            });
            // Insert only within this month, retaining its heading and chronology.
            if (!heading) return;
            let anchor = heading;
            group.forEach(row => { anchor.after(row); anchor = row; });
        });
        const printOrder = document.getElementById('vacations-monthly-print-order');
        if (printOrder) {
            const order = {};
            let month;
            [...table.tBodies[0].rows].forEach(row => {
                if (row.classList.contains('kf-vacation-monthly-month')) {
                    month = row.dataset.month;
                    order[month] = [];
                } else if (month) {
                    order[month].push(Number(row.cells[1].dataset.sort));
                }
            });
            printOrder.value = JSON.stringify(order);
        }
        headers.forEach((header, index) => {
            if (index === sortColumn) header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
            else header.removeAttribute('aria-sort');
        });
    };
    headers.forEach((header, index) => header.querySelector('button').addEventListener('click', () => {
        sortDirection = sortColumn === index ? -sortDirection : 1;
        sortColumn = index;
        rememberSort();
        sortRows();
    }));
    sortRows();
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
