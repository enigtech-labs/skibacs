document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('report-table');
    const container = table && table.closest('.core-report-table-wrap');
    if (!container) return;

    const headers = Array.from(table.querySelectorAll('thead th'));
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const filter = document.createElement('div');
    filter.className = 'core-report-filters class-report-filters';

    const fields = [
        ['lesson_select', 'Lesson select', 'All lesson selections'],
        ['lesson_label', 'Lesson label', 'All lessons'],
        ['discipline', 'Discipline', 'All disciplines'],
    ].map(([column, label, all]) => {
        const index = headers.findIndex((header) => header.textContent.trim() === column);
        const values = index < 0 ? [] : [...new Set(rows.map((row) => row.cells[index].textContent.trim()))];
        values.sort((a, b) => a.localeCompare(b));

        const select = document.createElement('select');
        select.setAttribute('aria-label', label);
        select.title = `Filter by ${label.toLowerCase()}. Display and print only; CSV and email include all rows.`;
        const allOption = document.createElement('option');
        allOption.value = '';
        allOption.textContent = all;
        select.appendChild(allOption);
        values.forEach((value, valueIndex) => {
            const option = document.createElement('option');
            option.value = String(valueIndex + 1);
            option.textContent = value || '(Blank)';
            select.appendChild(option);
        });
        filter.appendChild(select);
        return { index, values, select };
    });

    const empty = document.createElement('p');
    empty.textContent = 'No classes match the selected filters.';
    empty.setAttribute('role', 'status');
    empty.hidden = true;
    container.before(filter, empty);

    const update = () => {
        if (fields.some((field) => field.index < 0)) return;
        let visible = 0;
        for (const row of rows) {
            const matches = fields.every(({ index, values, select }) =>
                !select.value || row.cells[index].textContent.trim() === values[Number(select.value) - 1]
            );
            row.dataset.reportFilterMatch = String(matches);
            row.hidden = !matches || row.dataset.timeSlotMatch === 'false';
            if (!row.hidden) visible++;
        }
        empty.hidden = visible !== 0;
        table.dispatchEvent(new Event('private-report-filter-change'));
    };
    fields.forEach(({ select }) => select.addEventListener('change', update));
});
