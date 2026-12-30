document.addEventListener('DOMContentLoaded', () => {
	const form = document.getElementById('vacations-filter-form');
	const yearSelect = document.getElementById('vacations-year');
	if (form && yearSelect) {
		yearSelect.addEventListener('change', () => form.submit());
	}

	const table = document.querySelector('.vacations-annual .vacations-table');
	if (!form || !table?.tHead || !table.querySelector("[data-period-sort]")) return;

	const menu = document.querySelector('.side-nav-vert');
	if (menu) {
		const updateOffset = () => {
			const pinned = ['sticky', 'fixed'].includes(getComputedStyle(menu).position);
			table.tHead.style.top = pinned ? menu.getBoundingClientRect().height + 'px' : '0px';
		};
		updateOffset();
		if (window.ResizeObserver) new ResizeObserver(updateOffset).observe(menu);
		window.addEventListener('resize', updateOffset);
	}

	// Keep the server links for new tabs and for browsers without scripting.
	const links = [...table.tHead.querySelectorAll('a')];
	links.forEach((link, column) => {
		link.addEventListener('click', event => {
			if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
			const url = new URL(link.href);
			const direction = url.searchParams.get('sort_direction');
			const order = direction === 'asc' ? 1 : -1;
			event.preventDefault();
			const scrollTop = window.scrollY;
			for (const group of table.tBodies) {
				const periods = [...group.querySelectorAll('[data-period-sort]')].map(row => ({
					row, values: JSON.parse(row.dataset.periodSort)
				}));
				periods.sort(({values: a}, {values: b}) => {
					if (a[column] === b[column]) return a[0] - b[0];
					return a[column] < b[column] ? -order : order;
				});
				group.append(...periods.map(period => period.row));
			}
			links.forEach((item, index) => {
				const header = item.closest('th');
				const active = index === column;
				if (active) header.setAttribute('aria-sort', order === 1 ? 'ascending' : 'descending');
				else header.removeAttribute('aria-sort');
				item.querySelector('span').textContent = active ? (order === 1 ? '▲' : '▼') : '↕';
				const next = new URL(item.href);
				next.searchParams.set('sort_direction', active && order === 1 ? 'desc' : 'asc');
				item.href = next.href;
			});
			form.elements.sort_column.value = String(column);
			form.elements.sort_direction.value = direction;
			history.replaceState(history.state, '', url);
			window.scrollTo(window.scrollX, scrollTop);
		});
	});
});
