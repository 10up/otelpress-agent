import { test as setup, expect } from '@playwright/test';
import { ADMIN_STORAGE_STATE, DEBUG_LOG, runInWordPress } from './utils';

setup('Empty the debug log', async () => {
	runInWordPress('sh', '-c', `: > ${DEBUG_LOG}`);
});

setup('Log in as an administrator', async ({ page }) => {
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill('admin');
	await page.locator('#user_pass').fill('password');
	await page.locator('#wp-submit').click();
	await expect(page.locator('#wpadminbar')).toBeVisible();

	await page.context().storageState({ path: ADMIN_STORAGE_STATE });
});
