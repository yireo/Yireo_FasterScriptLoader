<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Integration;

use Magento\Framework\View\Result\Page;
use Yireo\FasterScriptLoader\Plugin\RewriteMageInitInPage;
use Yireo\IntegrationTestHelper\Test\Integration\AbstractTestCase;

/**
 * @magentoAppArea frontend
 */
class ModuleTest extends AbstractTestCase
{
    public function testModuleIsEnabled(): void
    {
        $this->assertModuleIsRegistered('Yireo_FasterScriptLoader');
        $this->assertModuleIsEnabled('Yireo_FasterScriptLoader');
    }

    public function testPluginIsRegistered(): void
    {
        $this->assertInterceptorPluginIsRegistered(
            Page::class,
            RewriteMageInitInPage::class,
            'Yireo_FasterScriptLoader::rewriteMageInitInPage'
        );
    }
}
