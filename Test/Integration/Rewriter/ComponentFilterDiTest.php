<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Integration\Rewriter;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\FasterScriptLoader\Rewriter\ComponentFilter;

/**
 * @magentoAppArea frontend
 */
class ComponentFilterDiTest extends TestCase
{
    public function testComponentsConfiguredInDiAreSkipped(): void
    {
        $componentFilter = Bootstrap::getObjectManager()->create(ComponentFilter::class);

        $skippedComponents = [
            'mage/gallery/gallery',
            'Magento_Catalog/js/validate-product',
            'Magento_Swatches/js/swatch-renderer',
            'Magento_Swatches/js/catalog-add-to-cart',
            'catalogAddToCart',
        ];

        foreach ($skippedComponents as $component) {
            $this->assertFalse($componentFilter->isAllowed($component), $component);
        }

        $this->assertTrue($componentFilter->isAllowed('collapsible'));
        $this->assertTrue($componentFilter->isAllowed('Magento_Ui/js/core/app'));
    }
}
