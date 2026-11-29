import {
    test,
    expect,
    configure,
    openFixturePage,
    getRawHtml,
    expectElementInit,
    getElementInit,
    getFixtureLog,
    expectWidget,
    getCspNonces,
    LUMA_THEME,
    PRODUCT,
    PRODUCT_URL,
    FIXTURE_COMPONENT,
} from '@yireo-faster-script-loader/faster-script-loader';

const isRelevantError = (message: string) => !message.includes('Failed to load resource');

test.describe('Faster script loader (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configure(page, LUMA_THEME);
    });

    test('moves all handled components into a single loader script', async function ({page}) {
        const html = await getRawHtml(page);

        expect(html.split('function fsl(').length - 1, 'Loader function').toBe(1);
        expect(html.match(/<script[^>]*>fsl\(\[/g) ?? [], 'Generated script').toHaveLength(1);
        expect(html, 'Markers').not.toMatch(/data-fsl-[a-f0-9]{12}-/);
        expect(html).not.toContain(`data-mage-init='{"${FIXTURE_COMPONENT}recorder"`);
        expect(html).not.toContain(`{".fsl-class"`);
        expect(html).toContain(`data-mage-init='{"${FIXTURE_COMPONENT}skipped"`);
        expect(html).toMatch(/<div id="fsl-with-id" data-fsl-id="[a-f0-9]{12}-\d+"><\/div>/);
    });

    test('initializes every component once with its own configuration', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-with-id', [{name: 'with-id'}]);
        await expectElementInit(page, '.fsl-without-id', [{name: 'without-id'}]);
        await expectElementInit(page, '.fsl-class', [{name: 'class'}, {name: 'class'}, {name: 'class'}]);
        await expectElementInit(page, '#fsl-object', [{name: 'object'}]);

        await expect.poll(() => getFixtureLog(page)).toContainEqual({name: 'virtual', hasElement: false});
        const log = await getFixtureLog(page);
        expect(log.filter(entry => entry.name === 'virtual')).toHaveLength(1);
    });

    test('initializes elements with duplicate ids on the right element', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '.fsl-duplicate-1', [{name: 'duplicate-1'}]);
        await expectElementInit(page, '.fsl-duplicate-2', [{name: 'duplicate-2'}]);
    });

    test('merges text/x-magento-init configuration into data-mage-init configuration', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-merge', [{name: 'merge', a: 1, b: 2, nested: {x: 1, y: 2}}]);
    });

    test('applies mixins before initializing the component', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-mixin', [{name: 'mixin', mixed: true}]);
    });

    test('falls back to a jQuery plugin when the module returns no function', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-plugin', [{name: 'plugin'}]);
    });

    test('logs a missing component without breaking other components', async function ({page, pageErrors, consoleErrors}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-after-missing', [{name: 'after-missing'}]);
        await expect.poll(() => consoleErrors.some(message => message.includes(FIXTURE_COMPONENT + 'missing') && isRelevantError(message)))
            .toBe(true);
        expect(pageErrors).toEqual([]);
        expect(await getElementInit(page, '#fsl-missing')).toEqual([{count: 0, config: null}]);
    });

    test('leaves skipped components to Magento', async function ({page}) {
        await openFixturePage(page);

        await expectElementInit(page, '#fsl-skipped', [{name: 'skipped'}]);
        await expect(page.locator('#fsl-skipped')).not.toHaveAttribute('data-fsl-id', /.*/);
    });

    test('renders the generated script with a nonce allowed by the CSP header', async function ({page}) {
        const response = await openFixturePage(page);
        const allowedNonces = await getCspNonces(await response.allHeaders());

        const nonces = await page.locator('script').evaluateAll((scripts: HTMLScriptElement[]) => scripts
            .filter(script => (script.textContent ?? '').startsWith('fsl([') || (script.textContent ?? '').includes('function fsl('))
            .map(script => script.nonce));
        expect(nonces).toHaveLength(2);

        // Magento only adds a nonce when the storefront policy does not allow 'unsafe-inline'
        if (allowedNonces.length > 0) {
            for (const nonce of nonces) {
                expect(nonce, 'Nonce of the loader scripts').not.toBe('');
                expect(allowedNonces).toContain(nonce);
            }
        }
    });

    test('keeps the storefront widgets working on the homepage', async function ({page, pageErrors, consoleErrors}) {
        const response = await page.goto('/?nocache=' + Date.now());
        expect(response?.status()).toBe(200);

        await expectWidget(page, 'nav.navigation > ul', 'mageMenu');
        await expectWidget(page, '#search', 'mageQuickSearch');
        await expectWidget(page, '.block-minicart', 'mageDropdownDialog');

        await page.locator('.action.showcart').click();
        await expect(page.locator('.block-minicart')).toBeVisible();

        expect(pageErrors).toEqual([]);
        expect(consoleErrors.filter(isRelevantError)).toEqual([]);
    });

    test('keeps the product page working', async function ({page, pageErrors}) {
        await configure(page, LUMA_THEME, {product: PRODUCT});
        const response = await page.goto(PRODUCT_URL);
        expect(response?.status(), 'Status of product page ' + PRODUCT_URL).toBe(200);

        await expect(page.locator('[data-gallery-role="gallery"]'), 'Gallery').toBeAttached();
        await expectWidget(page, '.product.data.items', 'mageTabs');

        await page.locator('#product-addtocart-button').click();
        await expect(page.locator('.minicart-wrapper .counter-number')).toHaveText('1', {timeout: 20000});

        expect(pageErrors).toEqual([]);
    });
});
