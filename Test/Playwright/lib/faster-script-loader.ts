import {test as baseTest, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const PRODUCT_SKU = 'yireo-faster-script-loader-product';
export const PRODUCT = {sku: PRODUCT_SKU, name: 'Yireo FasterScriptLoader Product'};
export const PRODUCT_URL = '/' + PRODUCT_SKU + '.html';

export const FIXTURE_HANDLE = 'faster_script_loader_fixture';
export const FIXTURE_COMPONENT = 'Yireo_FasterScriptLoaderTestFixture/js/';

const token = () => process.env.TEST_TOKEN;

/**
 * Configure the theme (and optionally a product) via the Loki_FunctionalTests configure endpoint
 *
 * The endpoint resets the theme to Magento/luma when `theme` is missing, so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string, payload: Record<string, any> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify({...payload, theme})},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    baseTest.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    const productErrors: string[] = data.result?.product?.errors ?? [];
    expect(productErrors, 'Configure product errors').toEqual([]);
}

/**
 * URL of a page rendering the fixture layout handle, with a unique parameter to bypass the Full Page Cache
 */
export function getFixtureUrl(): string {
    return '/loki_functional_tests/index/page?handles=' + FIXTURE_HANDLE + '&token=' + token() + '&nocache=' + Date.now() + Math.random();
}

export async function openFixturePage(page: Page) {
    const response = await page.goto(getFixtureUrl());
    expect(response?.status(), 'Status of fixture page').toBe(200);
    await expect(page.locator('#fsl-fixture'), 'Fixture block (is Yireo_FasterScriptLoaderTestFixture enabled?)').toBeAttached();
    return response!;
}

export async function getRawHtml(page: Page, url: string = getFixtureUrl()): Promise<string> {
    const response = await page.request.get(url);
    expect(response.status(), 'Status of ' + url).toBe(200);
    return response.text();
}

export async function getElementInit(page: Page, selector: string): Promise<{count: number, config: any}[]> {
    return page.locator(selector).evaluateAll((elements: HTMLElement[]) => elements.map(element => ({
        count: Number(element.dataset.fslInitCount ?? 0),
        config: element.dataset.fslConfig ? JSON.parse(element.dataset.fslConfig) : null,
    })));
}

export async function expectElementInit(page: Page, selector: string, configs: any[]) {
    await expect.poll(() => getElementInit(page, selector), `Initialization of ${selector}`)
        .toEqual(configs.map(config => ({count: 1, config})));
}

export async function getFixtureLog(page: Page): Promise<{name: string, hasElement: boolean}[]> {
    return page.evaluate(() => ((window as any).fslFixtureLog ?? [])
        .map((entry: any) => ({name: entry.name, hasElement: entry.hasElement})));
}

/**
 * Wait until the jQuery widget with the given name is created on the first element matching the selector
 */
export async function expectWidget(page: Page, selector: string, widgetName: string) {
    await expect(page.locator(selector).first()).toBeAttached();
    await expect.poll(() => page.evaluate(([selector, widgetName]) => new Promise(resolve => {
        (window as any).require(['jquery'], ($: any) => resolve(!!$(selector).first().data(widgetName)));
    }), [selector, widgetName]), `Widget ${widgetName} on ${selector}`).toBe(true);
}

/**
 * Return the nonces that are allowed by the CSP headers of the response
 */
export async function getCspNonces(headers: Record<string, string>): Promise<string[]> {
    const policy = [
        headers['content-security-policy'] ?? '',
        headers['content-security-policy-report-only'] ?? '',
    ].join(';');

    return [...policy.matchAll(/'nonce-([^']+)'/g)].map(match => match[1]);
}

export const test = baseTest.extend<{pageErrors: string[], consoleErrors: string[]}>({
    pageErrors: async ({page}, use) => {
        const pageErrors: string[] = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await use(pageErrors);
    },
    consoleErrors: async ({page}, use) => {
        const consoleErrors: string[] = [];
        page.on('console', message => {
            if (message.type() === 'error') {
                consoleErrors.push(message.text());
            }
        });
        await use(consoleErrors);
    },
});

export {expect};
