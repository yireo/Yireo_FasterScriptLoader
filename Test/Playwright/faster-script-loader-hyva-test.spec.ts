import {
    test,
    expect,
    configure,
    openFixturePage,
    getRawHtml,
    getFixtureLog,
    HYVA_THEME,
    PRODUCT,
    PRODUCT_URL,
    FIXTURE_COMPONENT,
} from '@yireo-faster-script-loader/faster-script-loader';

test.describe('Faster script loader (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configure(page, HYVA_THEME);
    });

    test('leaves the markup untouched', async function ({page}) {
        const html = await getRawHtml(page);

        expect(html).toContain(`<div id="fsl-with-id" data-mage-init='{"${FIXTURE_COMPONENT}recorder":{"name":"with-id"}}'></div>`);
        expect(html).toContain(`<script type="text/x-magento-init">{".fsl-class":`);
        expect(html).not.toContain('function fsl(');
        expect(html).not.toContain('fsl([');
        expect(html).not.toContain('data-fsl-id');
        expect(html).not.toMatch(/data-fsl-[a-f0-9]{12}-/);
    });

    test('does not cause errors with leftover Luma markup', async function ({page, pageErrors}) {
        await openFixturePage(page);
        await page.waitForLoadState('load');

        expect(await page.evaluate(() => typeof (window as any).require)).toBe('undefined');
        expect(await getFixtureLog(page)).toEqual([]);
        expect(pageErrors).toEqual([]);
    });

    test('does not cause errors on the homepage and product page', async function ({page, pageErrors}) {
        await configure(page, HYVA_THEME, {product: PRODUCT});

        for (const url of ['/?nocache=' + Date.now(), PRODUCT_URL]) {
            const html = await getRawHtml(page, url);
            expect(html, 'Loader on ' + url).not.toContain('function fsl(');

            const response = await page.goto(url);
            expect(response?.status(), 'Status of ' + url).toBe(200);
            await page.waitForLoadState('load');
        }

        expect(pageErrors).toEqual([]);
    });
});
