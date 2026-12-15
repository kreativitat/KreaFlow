/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com> */
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('vacations-monthly-year')?.addEventListener('change', () => {
        document.getElementById('vacations-monthly-filter').requestSubmit();
    });
    document.getElementById('vacations-monthly-print')?.addEventListener('click', () => window.print());
});
