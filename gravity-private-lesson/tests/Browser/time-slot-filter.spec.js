// @ts-check
'use strict';

const path = require('path');
const { test, expect } = require('@playwright/test');

const assets = path.join(__dirname, '../../asset/js');
const timeScript = path.join(assets, 'time-slot-filter.js');
const slots = '["Friday Evening","Saturday Afternoon","Sunday Morning",""]';

for (const report of ['signup', 'class', 'ability', 'age']) {
	test(`${report} report filters by time slot and preserves other filters`, async ({ page }) => {
		const headers = report === 'signup'
			? '<th>lesson_group</th>'
			: '<th>lesson_select</th><th>lesson_label</th><th>discipline</th>';
		const cells = report === 'signup'
			? ['<td>Private</td>', '<td>Private</td>', '<td>Household</td>', '<td>Private</td>']
			: [
				'<td>priv_ski</td><td>First</td><td>Ski</td>',
				'<td>priv_ski</td><td>Second</td><td>Ski</td>',
				'<td>multi_sb</td><td>Third</td><td>Snowboard</td>',
				'<td>priv_ski</td><td>Unknown</td><td>Ski</td>',
			];
		await page.setContent(`
			<div class="core-report-table-wrap"><table id="report-table">
				<thead><tr>${headers}</tr></thead><tbody>${cells.map(cell => `<tr>${cell}</tr>`).join('')}</tbody>
			</table></div><div id="pl-report-time-slots" hidden data-slots='${slots}'></div>
		`);
		if (report === 'signup' || report === 'class') {
			await page.addScriptTag({ path: path.join(assets, report === 'signup' ? 'signup-report-filter.js' : 'class-report-filters.js') });
		}
		await page.addScriptTag({ path: timeScript });
		await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));

		const select = page.getByLabel('Time slot');
		const rows = page.locator('#report-table tbody tr');
		await expect(page.locator('.core-report-filters select').first()).toHaveAttribute('aria-label', 'Time slot');
		await expect(select.locator('option')).toHaveText([
			'All time slots', 'Wednesday', 'Thursday', 'Friday', 'Saturday Morning',
			'Saturday Afternoon', 'Sunday Morning', 'Sunday Afternoon',
		]);
		await select.selectOption('Friday Night');
		await expect(rows.nth(0)).toBeVisible();
		await expect(rows.nth(1)).toBeHidden();
		await select.selectOption('Saturday Afternoon');
		await expect(rows.nth(1)).toBeVisible();
		await expect(rows.nth(3)).toBeHidden();

		if (report === 'signup' || report === 'class') {
			const other = report === 'signup'
				? page.getByLabel('Lesson group', { exact: true })
				: page.getByLabel('Discipline', { exact: true });
			await other.selectOption({ label: report === 'signup' ? 'Household' : 'Snowboard' });
			await expect(page.getByRole('status')).toBeVisible();
			await select.selectOption('Sunday Morning');
			await expect(rows.nth(2)).toBeVisible();
			await expect(page.getByRole('status')).toBeHidden();
			await other.selectOption('');
		}

		await select.selectOption('');
		for (const row of await rows.all()) await expect(row).toBeVisible();
	});
}

test('time slot filter keeps the original empty state', async ({ page }) => {
	await page.setContent('<div class="core-report-table-wrap"><table id="report-table"><thead><tr></tr></thead><tbody><tr><td>No data available.</td></tr></tbody></table></div><div id="pl-report-time-slots" hidden data-slots="[]"></div>');
	await page.addScriptTag({ path: timeScript });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
	await page.getByLabel('Time slot').selectOption('Friday Night');
	await expect(page.locator('#report-table tbody tr')).toBeVisible();
	await expect(page.getByRole('status')).toBeHidden();
});
