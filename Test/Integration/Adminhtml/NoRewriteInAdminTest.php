<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Integration\Adminhtml;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class NoRewriteInAdminTest extends AbstractBackendController
{
    public function testAdminPageIsNotRewritten(): void
    {
        $this->dispatch('backend/admin/dashboard/index');
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $body = (string)$response->getBody();

        $this->assertStringContainsString('</body>', $body);
        $this->assertTrue(
            str_contains($body, 'data-mage-init') || str_contains($body, 'text/x-magento-init'),
            'Admin page contains data-mage-init or text/x-magento-init'
        );
        $this->assertStringNotContainsString('function fsl(', $body);
        $this->assertStringNotContainsString('data-fsl-id', $body);
    }
}
