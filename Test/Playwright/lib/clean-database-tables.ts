import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export type Theme = 'luma' | 'hyva';

const token = () => process.env.TEST_TOKEN;

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

export function listTables(): string[] {
    const result = runMagento(['db:table:list']);
    expect(result.status, result.output).toBe(0);

    return result.output.split('\n').map(line => line.trim()).filter(line => line !== '');
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time
 */
export async function configureStore(page: Page, theme: Theme, payload: Record<string, any> = {}) {
    const requestData = theme === 'hyva' ? {...payload, theme: HYVA_THEME} : payload;
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify(requestData)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [...(data.error ? [String(data.error)] : []), ...(data.result?.theme?.errors ?? [])];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

export async function expectHomepage(page: Page) {
    const response = await page.goto('/');
    expect(response?.status()).toBe(200);
    await expect(page.locator('body')).toHaveClass(/cms-index-index/);
}

/**
 * Scenarios shared by the Luma and Hyva spec files: The commands should never break the storefront
 */
export function defineCleanDatabaseTablesTests(theme: Theme) {
    test('lists the core tables while the homepage keeps working', async function ({page}) {
        await configureStore(page, theme);

        const tables = listTables();
        expect(tables.some(table => table.endsWith('cms_page'))).toBe(true);
        expect(tables.some(table => table.endsWith('core_config_data'))).toBe(true);

        await expectHomepage(page);
    });

    test('refuses to remove a table declared by a module without --force', async function ({page}) {
        await configureStore(page, theme);

        const cmsPageTable = listTables().find(table => table.endsWith('cms_page'));
        expect(cmsPageTable).toBeDefined();

        const result = runMagento(['db:table:remove', cmsPageTable!, '-n']);
        expect(result.status, result.output).not.toBe(0);
        expect(result.output).toContain('declared by an enabled module');

        expect(listTables()).toContain(cmsPageTable);
        await expectHomepage(page);
    });

    test('fails to remove a missing table without affecting the storefront', async function ({page}) {
        await configureStore(page, theme);

        const result = runMagento(['db:table:remove', 'playwright_missing_table', '--force']);
        expect(result.status, result.output).not.toBe(0);
        expect(result.output).toContain('does not exist');

        await expectHomepage(page);
    });
}
