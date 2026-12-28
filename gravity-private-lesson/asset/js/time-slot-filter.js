document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('report-table');
    const container = table && table.closest('.core-report-table-wrap');
    const source = document.getElementById('pl-report-time-slots');
    if (!container || !source) return;

    let slots;
    try {
        slots = JSON.parse(source.dataset.slots);
        if (!Array.isArray(slots)) return;
    } catch (error) {
        return;
    }

    const rows = Array.from(table.querySelectorAll('tbody tr'));
    let filter = document.querySelector('.signup-report-filter, .class-report-filters');
    let empty = container.previousElementSibling;
    if (!filter) {
        filter = document.createElement('div');
        filter.className = 'core-report-filters class-report-filters';
        empty = document.createElement('p');
        empty.setAttribute('role', 'status');
        empty.hidden = true;
        container.before(filter, empty);
    }
    empty.textContent = 'No rows match the selected filters.';

    const select = document.createElement('select');
    select.setAttribute('aria-label', 'Time slot');
    select.title = 'Filter by time slot. Display and print only; CSV and email include all rows. Lessons without a catalog time slot appear only under All.';
    for (const [value, label] of [
        ['', 'All time slots'],
        ['Wednesday Morning', 'Wednesday'],
        ['Thursday Night', 'Thursday'],
        ['Friday Night', 'Friday'],
        ['Saturday Morning', 'Saturday Morning'],
        ['Saturday Afternoon', 'Saturday Afternoon'],
        ['Sunday Morning', 'Sunday Morning'],
        ['Sunday Afternoon', 'Sunday Afternoon'],
    ]) {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = label;
        select.appendChild(option);
    }
    filter.prepend(select);

    const normalize = (slot) => String(slot || '').trim().toLowerCase().replace(/\bevening$/, 'night');
    const updateStatus = () => {
        empty.hidden = slots.length === 0 || rows.some((row) => !row.hidden);
    };
    select.addEventListener('change', () => {
        if (slots.length !== rows.length) return;
        rows.forEach((row, index) => {
            const matches = !select.value || normalize(slots[index]) === normalize(select.value);
            row.dataset.timeSlotMatch = String(matches);
            row.hidden = !matches || row.dataset.reportFilterMatch === 'false';
        });
        updateStatus();
    });
    table.addEventListener('private-report-filter-change', updateStatus);
});
