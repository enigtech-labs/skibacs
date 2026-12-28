document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('report-table');
    const container = table && table.closest('.core-report-table-wrap');
    if (!container) return;

    const headers = Array.from(table.querySelectorAll('thead th'));
    const groupIndex = headers.findIndex((header) => header.textContent.trim() === 'lesson_group');

    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const filter = document.createElement('div');
    filter.className = 'core-report-filters signup-report-filter';

    const select = document.createElement('select');
    select.id = 'signup-lesson-group';
    select.setAttribute('aria-label', 'Lesson group');
    for (const [value, text] of [['', 'All groups'], ['Private', 'Private'], ['Household', 'Household']]) {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = text;
        select.appendChild(option);
    }

    const hint = document.createElement('span');
    hint.className = 'signup-filter-hint';
    const hintButton = document.createElement('button');
    hintButton.type = 'button';
    hintButton.textContent = '?';
    hintButton.setAttribute('aria-label', 'About the lesson group filter');
    hintButton.setAttribute('aria-describedby', 'signup-filter-hint-text');
    const hintText = document.createElement('span');
    hintText.id = 'signup-filter-hint-text';
    hintText.className = 'signup-filter-hint-text';
    hintText.setAttribute('role', 'tooltip');
    hintText.textContent = 'Filter by lesson group. Applies to display and print only; CSV and email include all signups.';
    hint.append(hintButton, hintText);
    const empty = document.createElement('p');
    empty.textContent = 'No signups match the selected lesson group.';
    empty.setAttribute('role', 'status');
    empty.hidden = true;

    filter.append(select, hint);
    container.before(filter, empty);

    select.addEventListener('change', () => {
        if (groupIndex < 0) return;
        let visible = 0;
        for (const row of rows) {
            const cell = row.cells[groupIndex];
            const matches = !select.value || (cell && cell.textContent.trim() === select.value);
            row.dataset.reportFilterMatch = String(Boolean(matches));
            row.hidden = !matches || row.dataset.timeSlotMatch === 'false';
            if (!row.hidden) visible++;
        }
        empty.hidden = visible !== 0;
        table.dispatchEvent(new Event('private-report-filter-change'));
    });
});
