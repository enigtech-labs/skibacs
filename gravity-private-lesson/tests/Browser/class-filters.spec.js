// @ts-check
'use strict';

const path = require('path');
const { test, expect } = require('@playwright/test');

const script = path.join(__dirname, '../../asset/js/class-report-filters.js');
const coreStyles = path.join(__dirname, '../../../skibacs-core/php/wordpress/asset/css/report-admin.css');
const styles = path.join(__dirname, '../../asset/css/report-admin-private.css');

test('class filters combine selections and restore all rows', async ({ page }) => {
	await page.setContent(`
		<div class="wp-core-ui"><div class="core-report-table-wrap">
			<table id="report-table">
				<thead><tr><th>lesson_select</th><th>lesson_label</th><th>discipline</th></tr></thead>
				<tbody>
					<tr><td>priv_ski</td><td>Morning</td><td>Ski</td></tr>
					<tr><td>priv_ski</td><td>Afternoon</td><td>Ski</td></tr>
					<tr><td>multi_sb</td><td>Morning</td><td>Snowboard</td></tr>
					<tr><td>multi_sb</td><td>Evening</td><td></td></tr>
				</tbody>
			</table>
		</div></div>
	`);
	await page.addStyleTag({ path: coreStyles });
	await page.addStyleTag({ path: styles });
	await page.addScriptTag({ path: script });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));

	const lessonSelect = page.getByLabel('Lesson select', { exact: true });
	const lessonLabel = page.getByLabel('Lesson label', { exact: true });
	const discipline = page.getByLabel('Discipline', { exact: true });
	const rows = page.locator('#report-table tbody tr');
	await expect(lessonSelect).toHaveCSS('height', '24px');
	await expect(lessonSelect).toHaveAttribute('title', /CSV and email include all rows/);
	await expect(lessonSelect.locator('option')).toHaveText(['All lesson selections', 'multi_sb', 'priv_ski']);
	await lessonSelect.selectOption({ label: 'priv_ski' });
	await lessonLabel.selectOption({ label: 'Morning' });
	await discipline.selectOption({ label: 'Ski' });
	await expect(rows.nth(0)).toBeVisible();
	await expect(rows.nth(1)).toBeHidden();
	await expect(rows.nth(2)).toBeHidden();
	await page.emulateMedia({ media: 'print' });
	await expect(rows.nth(1)).toBeHidden();
	await expect(lessonSelect).toBeHidden();
	await page.emulateMedia({ media: 'screen' });

	await discipline.selectOption({ label: 'Snowboard' });
	await expect(page.getByRole('status')).toBeVisible();
	for (const row of await rows.all()) await expect(row).toBeHidden();
	await lessonSelect.selectOption('');
	await lessonLabel.selectOption('');
	await discipline.selectOption({ label: '(Blank)' });
	await expect(rows.nth(3)).toBeVisible();
	await expect(rows.nth(0)).toBeHidden();
	await discipline.selectOption('');
	await expect(page.getByRole('status')).toBeHidden();
	for (const row of await rows.all()) await expect(row).toBeVisible();
});

test('class filters preserve the empty report message', async ({ page }) => {
	await page.setContent('<div class="core-report-table-wrap"><table id="report-table"><thead><tr></tr></thead><tbody><tr><td>No class data available.</td></tr></tbody></table></div>');
	await page.addScriptTag({ path: script });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
	await expect(page.locator('.class-report-filters select')).toHaveCount(3);
	await expect(page.locator('#report-table tbody tr')).toBeVisible();
	await expect(page.getByRole('status')).toBeHidden();
});
