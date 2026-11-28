<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Unit\Plugin;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\Response\HttpInterface as HttpResponseInterface;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\FasterScriptLoader\Plugin\RewriteMageInitInPage;
use Yireo\FasterScriptLoader\Rewriter\MageInitRewriter;
use Yireo\FasterScriptLoader\Theme\IsHyvaTheme;

class RewriteMageInitInPageTest extends TestCase
{
    private const HTML = '<html><body><div data-mage-init=\'{"a":{}}\'></div></body></html>';

    public function testHtmlResponseIsRewritten(): void
    {
        $rewriter = $this->createMock(MageInitRewriter::class);
        $rewriter->expects($this->once())->method('rewrite')->with(self::HTML)->willReturn('rewritten');

        $response = $this->createResponse(self::HTML, 'text/html; charset=UTF-8');
        $response->expects($this->once())->method('setBody')->with('rewritten');

        $page = $this->createStub(Page::class);
        $result = $this->createPlugin($rewriter)->afterRenderResult($page, $page, $response);
        $this->assertSame($page, $result);
    }

    /**
     * @dataProvider getRewrittenStatusCodes
     */
    public function testHtmlResponseWithoutContentTypeIsRewritten(int $statusCode): void
    {
        $rewriter = $this->createMock(MageInitRewriter::class);
        $rewriter->expects($this->once())->method('rewrite')->willReturn('rewritten');

        $response = $this->createResponse(self::HTML, null, $statusCode);
        $response->expects($this->once())->method('setBody')->with('rewritten');

        $page = $this->createStub(Page::class);
        $this->createPlugin($rewriter)->afterRenderResult($page, $page, $response);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function getRewrittenStatusCodes(): array
    {
        return ['ok' => [200], 'not found' => [404], 'server error' => [500]];
    }

    public function testNonHttpResponseIsIgnored(): void
    {
        $rewriter = $this->createMock(MageInitRewriter::class);
        $rewriter->expects($this->never())->method('rewrite');

        $page = $this->createStub(Page::class);
        $response = $this->createStub(HttpResponseInterface::class);
        $result = $this->createPlugin($rewriter)->afterRenderResult($page, 'result', $response);
        $this->assertSame('result', $result);
    }

    public function testAjaxRequestIsIgnored(): void
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('isAjax')->willReturn(true);

        $this->assertResponseIsIgnored($this->createResponse(self::HTML, 'text/html'), $request);
    }

    /**
     * @dataProvider getRedirectStatusCodes
     */
    public function testRedirectIsIgnored(int $statusCode): void
    {
        $this->assertResponseIsIgnored($this->createResponse(self::HTML, 'text/html', $statusCode));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function getRedirectStatusCodes(): array
    {
        return ['moved' => [301], 'found' => [302], 'not modified' => [304], 'temporary' => [307]];
    }

    /**
     * @dataProvider getNonHtmlContentTypes
     */
    public function testNonHtmlContentTypeIsIgnored(string $contentType): void
    {
        $this->assertResponseIsIgnored($this->createResponse(self::HTML, $contentType));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function getNonHtmlContentTypes(): array
    {
        return [
            'json' => ['application/json'],
            'javascript' => ['application/javascript'],
            'xml' => ['text/xml'],
            'html later in value' => ['application/xhtml+xml; text/html'],
        ];
    }

    public function testBodyWithoutClosingBodyTagIsIgnored(): void
    {
        $this->assertResponseIsIgnored($this->createResponse('<div data-mage-init=\'{"a":{}}\'></div>', 'text/html'));
    }

    public function testHyvaThemeIsIgnored(): void
    {
        $isHyvaTheme = $this->createStub(IsHyvaTheme::class);
        $isHyvaTheme->method('execute')->willReturn(true);

        $this->assertResponseIsIgnored($this->createResponse(self::HTML, 'text/html'), null, $isHyvaTheme);
    }

    private function assertResponseIsIgnored(
        HttpResponse&MockObject $response,
        ?RequestInterface $request = null,
        ?IsHyvaTheme $isHyvaTheme = null
    ): void {
        $rewriter = $this->createMock(MageInitRewriter::class);
        $rewriter->expects($this->never())->method('rewrite');
        $response->expects($this->never())->method('setBody');

        $page = $this->createStub(Page::class);
        $result = $this->createPlugin($rewriter, $request, $isHyvaTheme)->afterRenderResult($page, $page, $response);
        $this->assertSame($page, $result);
    }

    private function createPlugin(
        MageInitRewriter $rewriter,
        ?RequestInterface $request = null,
        ?IsHyvaTheme $isHyvaTheme = null
    ): RewriteMageInitInPage {
        if ($isHyvaTheme === null) {
            $isHyvaTheme = $this->createStub(IsHyvaTheme::class);
            $isHyvaTheme->method('execute')->willReturn(false);
        }

        return new RewriteMageInitInPage(
            $rewriter,
            $request ?? $this->createStub(HttpRequest::class),
            $isHyvaTheme
        );
    }

    private function createResponse(string $body, ?string $contentType, int $statusCode = 200): HttpResponse&MockObject
    {
        $header = false;
        if ($contentType !== null) {
            $header = $this->createStub(HeaderInterface::class);
            $header->method('getFieldValue')->willReturn($contentType);
        }

        $response = $this->createMock(HttpResponse::class);
        $response->method('getBody')->willReturn($body);
        $response->method('getHttpResponseCode')->willReturn($statusCode);
        $response->method('getHeader')->with('Content-Type')->willReturn($header);

        return $response;
    }
}
