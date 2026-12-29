document.addEventListener('DOMContentLoaded', () => {
	const form = document.getElementById('vacations-filter-form');
	const yearSelect = document.getElementById('vacations-year');
	if (form && yearSelect) {
		yearSelect.addEventListener('change', () => form.submit());
	}
});
