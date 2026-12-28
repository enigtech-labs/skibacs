// @ts-check
'use strict';

const path = require('path');
const { test, expect } = require('@playwright/test');

const script = path.join(__dirname, '../../asset/js/signup-report-filter.js');
const styles = path.join(__dirname, '../../asset/css/report-admin-private.css');
const coreStyles = path.join(__dirname, '../../../skibacs-core/php/wordpress/asset/css/report-admin.css');

test('lesson group filter changes visible rows and print output without removing data', async ({ page }) => {
	await page.setContent(`
		<div class="wp-core-ui"><div class="core-report-table-wrap">
			<table id="report-table">
				<thead><tr><th>member_name</th><th>lesson_group</th></tr></thead>
				<tbody>
					<tr><td>First</td><td>Private</td></tr>
					<tr><td>Second</td><td>Household</td></tr>
					<tr><td>Third</td><td>Private</td></tr>
				</tbody>
			</table>
		</div></div>
	`);
	await page.addStyleTag({ path: coreStyles });
	await page.addStyleTag({ path: styles });
	await page.addScriptTag({ path: script });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));

	const filter = page.getByLabel('Lesson group', { exact: true });
	const rows = page.locator('#report-table tbody tr');
	await expect(filter.locator('option')).toHaveText(['All groups', 'Private', 'Household']);
	await expect(page.locator('.signup-report-filter label')).toHaveCount(0);
	await expect(filter).toHaveCSS('height', '24px');
	await expect(page.locator('.signup-report-filter')).toHaveCSS('margin-top', '16px');
	const hint = page.getByRole('tooltip');
	await expect(hint).toBeHidden();
	await page.getByRole('button', { name: 'About the lesson group filter' }).focus();
	await expect(hint).toBeVisible();
	await expect(hint).toHaveText('Filter by lesson group. Applies to display and print only; CSV and email include all signups.');
	await filter.selectOption('Private');
	await expect(rows.nth(0)).toBeVisible();
	await expect(rows.nth(1)).toBeHidden();
	await expect(rows.nth(2)).toBeVisible();
	await page.emulateMedia({ media: 'print' });
	await expect(rows.nth(1)).toBeHidden();
	await expect(filter).toBeHidden();
	await page.emulateMedia({ media: 'screen' });

	await filter.selectOption('Household');
	await expect(rows.nth(0)).toBeHidden();
	await expect(rows.nth(1)).toBeVisible();
	await expect(rows.nth(2)).toBeHidden();
	await filter.selectOption('');
	await expect(rows).toHaveCount(3);
	for (const row of await rows.all()) await expect(row).toBeVisible();
});

test('filter handles no matching rows and an empty report', async ({ page }) => {
	await page.setContent(`
		<div class="core-report-table-wrap"><table id="report-table">
			<thead><tr><th>lesson_group</th></tr></thead>
			<tbody><tr><td>Private</td></tr></tbody>
		</table></div>
	`);
	await page.addScriptTag({ path: script });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
	await page.getByLabel('Lesson group', { exact: true }).selectOption('Household');
	await expect(page.getByRole('status')).toHaveText('No signups match the selected lesson group.');
	await expect(page.locator('#report-table tbody tr')).toBeHidden();
	await page.getByLabel('Lesson group', { exact: true }).selectOption('');
	await expect(page.getByRole('status')).toBeHidden();

	await page.setContent('<div class="core-report-table-wrap"><table id="report-table"><thead><tr></tr></thead><tbody><tr><td>No signup records found.</td></tr></tbody></table></div>');
	await page.addScriptTag({ path: script });
	await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
	await page.getByLabel('Lesson group', { exact: true }).selectOption('Household');
	await expect(page.locator('#report-table tbody tr')).toBeVisible();
	await expect(page.getByRole('status')).toBeHidden();
});
