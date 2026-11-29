<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Integration\Theme;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Theme\Model\Theme;
use PHPUnit\Framework\TestCase;
use Yireo\FasterScriptLoader\Plugin\RewriteMageInitInPage;
use Yireo\FasterScriptLoader\Theme\IsHyvaTheme;

/**
 * @magentoAppArea frontend
 */
class HyvaThemeTest extends TestCase
{
    private const HTML = '<!doctype html><html><body>'
        . '<div id="foo" data-mage-init=\'{"collapsible":{}}\'></div>'
        . '</body></html>';

    private ?ThemeInterface $originalTheme = null;

    protected function setUp(): void
    {
        $this->originalTheme = $this->getDesign()->getDesignTheme();
    }

    protected function tearDown(): void
    {
        if ($this->originalTheme !== null) {
            $this->getDesign()->setDesignTheme($this->originalTheme);
        }
    }

    public function testLumaIsNotDetectedAsHyva(): void
    {
        $this->getDesign()->setDesignTheme('Magento/luma', 'frontend');
        $this->assertFalse(Bootstrap::getObjectManager()->get(IsHyvaTheme::class)->execute());
    }

    public function testChildOfHyvaThemeIsDetected(): void
    {
        $this->setTheme('Vendor/child', 'Hyva/default');
        $this->assertTrue(Bootstrap::getObjectManager()->get(IsHyvaTheme::class)->execute());
    }

    public function testResponseIsNotRewrittenWithHyvaTheme(): void
    {
        $this->setTheme('Hyva/default');

        $response = Bootstrap::getObjectManager()->create(HttpResponse::class);
        $response->setHeader('Content-Type', 'text/html', true);
        $response->setBody(self::HTML);

        $objectManager = Bootstrap::getObjectManager();
        $page = $objectManager->get(PageFactory::class)->create();
        $objectManager->get(RewriteMageInitInPage::class)->afterRenderResult($page, $page, $response);

        $this->assertSame(self::HTML, (string)$response->getBody());
    }

    private function setTheme(string $code, ?string $parentCode = null): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $theme = $objectManager->create(Theme::class);
        $theme->setCode($code);
        $theme->setArea('frontend');

        $parentTheme = null;
        if ($parentCode !== null) {
            $parentTheme = $objectManager->create(Theme::class);
            $parentTheme->setCode($parentCode);
            $parentTheme->setArea('frontend');
        }

        $theme->setData('parent_theme', $parentTheme);
        $this->getDesign()->setDesignTheme($theme);
    }

    private function getDesign(): DesignInterface
    {
        return Bootstrap::getObjectManager()->get(DesignInterface::class);
    }
}
