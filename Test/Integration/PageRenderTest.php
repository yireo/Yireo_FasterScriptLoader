<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Integration;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * @magentoAppArea frontend
 */
class PageRenderTest extends AbstractController
{
    private const MARKER_PATTERN = '#data-fsl-[a-f0-9]{12}-#';

    private const SKIPPED_COMPONENTS = [
        'mage/gallery/gallery',
        'Magento_Catalog/js/validate-product',
        'Magento_Swatches/js/swatch-renderer',
        'Magento_Swatches/js/catalog-add-to-cart',
        'catalogAddToCart',
    ];

    public function testHomepageScriptsAreRenderedThroughLoader(): void
    {
        $body = $this->dispatchAndGetBody('/');

        $this->assertSame(1, substr_count($body, 'function fsl('));
        $this->assertSame(1, preg_match_all('#<script[^>]*>fsl\(\[#', $body));
        $this->assertStringNotContainsString('require([', $this->getGeneratedScript($body));
        $this->assertDoesNotMatchRegularExpression(self::MARKER_PATTERN, $body);
    }

    public function testHomepageOnlyKeepsSkippedComponents(): void
    {
        $body = $this->dispatchAndGetBody('/');

        foreach ($this->getRemainingComponents($body) as $component) {
            $this->assertContains($component, self::SKIPPED_COMPONENTS, 'Component left in markup: ' . $component);
        }
    }

    public function testGeneratedScriptReferencesExistingElements(): void
    {
        $body = $this->dispatchAndGetBody('/');

        $entries = $this->getEntries($body);
        $this->assertNotEmpty($entries);
        foreach ($entries as $entry) {
            $this->assertArrayHasKey('component', $entry);
            $this->assertArrayHasKey('config', $entry);
            if (isset($entry['target']['fslId'])) {
                $this->assertStringContainsString('data-fsl-id="' . $entry['target']['fslId'] . '"', $body);
                continue;
            }

            $this->assertArrayHasKey('selector', $entry['target']);
        }
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testProductPageKeepsSkippedComponents(): void
    {
        $product = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class)->get('simple');
        $body = $this->dispatchAndGetBody('catalog/product/view/id/' . $product->getId());

        $remainingComponents = $this->getRemainingComponents($body);
        $this->assertContains('mage/gallery/gallery', $remainingComponents);
        $this->assertContains('Magento_Catalog/js/validate-product', $remainingComponents);
        $this->assertNotContains('mage/gallery/gallery', array_column($this->getEntries($body), 'component'));
        $this->assertNotContains('Magento_Catalog/js/validate-product', array_column($this->getEntries($body), 'component'));
        $this->assertDoesNotMatchRegularExpression(self::MARKER_PATTERN, $body);
    }

    /**
     * @magentoCache full_page enabled
     */
    public function testRepeatedRequestWithFullPageCacheIsRewritten(): void
    {
        $firstBody = $this->dispatchAndGetBody('/');
        $this->resetRequest();
        $secondBody = $this->dispatchAndGetBody('/');

        foreach ([$firstBody, $secondBody] as $body) {
            $this->assertSame(1, substr_count($body, 'function fsl('));
            $this->assertSame(1, preg_match_all('#<script[^>]*>fsl\(\[#', $body));
            $this->assertDoesNotMatchRegularExpression(self::MARKER_PATTERN, $body);
        }
    }

    /**
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testScriptsGetNonceWithoutUnsafeInline(): void
    {
        $body = $this->dispatchAndGetBody('/');

        $this->assertSame(1, preg_match('#<script nonce="([^"]+)">\s*function fsl\(#', $body, $loaderMatch));
        $this->assertSame(1, preg_match('#<script nonce="([^"]+)">fsl\(\[#', $body, $generatedMatch));
        $this->assertSame($loaderMatch[1], $generatedMatch[1]);
    }

    private function dispatchAndGetBody(string $uri): string
    {
        $this->dispatch($uri);
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return (string)$response->getBody();
    }

    private function getGeneratedScript(string $body): string
    {
        $this->assertSame(1, preg_match('#<script[^>]*>(fsl\(\[.*?\]\);)</script>#s', $body, $match));

        return $match[1];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getEntries(string $body): array
    {
        $script = $this->getGeneratedScript($body);

        return json_decode(substr($script, 4, -2), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return string[]
     */
    private function getRemainingComponents(string $body): array
    {
        $document = new DOMDocument();
        $previousSetting = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $body);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        $xpath = new DOMXPath($document);
        $components = [];
        foreach ($xpath->query('//*[@data-mage-init]') ?: [] as $element) {
            if (!$element instanceof DOMElement) {
                continue;
            }

            $data = json_decode($element->getAttribute('data-mage-init'), true);
            $components = array_merge($components, array_keys(is_array($data) ? $data : []));
        }

        foreach ($xpath->query('//script[@type="text/x-magento-init"]') ?: [] as $script) {
            $data = json_decode($script->textContent, true);
            foreach (is_array($data) ? $data : [] as $selectorComponents) {
                $components = array_merge($components, array_keys(is_array($selectorComponents) ? $selectorComponents : []));
            }
        }

        return array_values(array_unique($components));
    }
}
