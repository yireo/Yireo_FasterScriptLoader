<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Unit\Rewriter;

use Magento\Framework\View\Helper\SecureHtmlRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\FasterScriptLoader\Rewriter\ComponentFilter;
use Yireo\FasterScriptLoader\Rewriter\MageInitRewriter;

class MageInitRewriterTest extends TestCase
{
    private const MARKER_PATTERN = '#data-fsl-[a-f0-9]{12}-#';

    public function testAttributeIsMovedIntoScript(): void
    {
        $html = $this->rewrite('<div id="foo" class="a" data-mage-init=\'{"collapsible":{"active":true}}\'>x</div>');

        $this->assertStringNotContainsString('data-mage-init', $html);
        $fslId = $this->getFslId($html);
        $this->assertStringContainsString('<div id="foo" class="a" data-fsl-id="' . $fslId . '">x</div>', $html);
        $this->assertSame(
            [['component' => 'collapsible', 'config' => ['active' => true], 'target' => ['fslId' => $fslId]]],
            $this->getEntries($html)
        );
        $this->assertDoesNotMatchRegularExpression(self::MARKER_PATTERN, $html);
    }

    public function testElementGetsOneFslIdForAllComponents(): void
    {
        $html = $this->rewrite('<div data-mage-init=\'{"a":{},"b":{}}\'></div>');

        $this->assertSame(1, preg_match('#<div data-fsl-id="([a-f0-9]{12}-0)"></div>#', $html, $match));
        $this->assertSame(
            [['fslId' => $match[1]], ['fslId' => $match[1]]],
            array_column($this->getEntries($html), 'target')
        );
        $this->assertStringNotContainsString(' id=', $html);
    }

    public function testElementsWithSameIdGetDifferentFslIds(): void
    {
        $html = $this->rewrite(
            '<div id="dup" data-mage-init=\'{"a":{"n":1}}\'></div><div id="dup" data-mage-init=\'{"a":{"n":2}}\'></div>'
        );

        $this->assertSame(2, substr_count($html, 'id="dup"'));
        $this->assertSame(2, preg_match_all('#id="dup" data-fsl-id="([a-f0-9]{12}-\d+)"#', $html, $matches));
        $this->assertNotSame($matches[1][0], $matches[1][1]);
        $this->assertSame(
            [['fslId' => $matches[1][0]], ['fslId' => $matches[1][1]]],
            array_column($this->getEntries($html), 'target')
        );
    }

    public function testElementsWithoutIdGetUniqueFslIds(): void
    {
        $html = $this->rewrite(str_repeat('<div data-mage-init=\'{"a":{}}\'></div>', 3));

        preg_match_all('#data-fsl-id="([a-f0-9]{12})-(\d+)"#', $html, $matches);
        $this->assertSame(['0', '1', '2'], $matches[2]);
        $this->assertCount(1, array_unique($matches[1]));
    }

    public function testExistingIdWithSpecialCharactersIsLeftAlone(): void
    {
        $html = $this->rewrite('<div id="a&quot;b&amp;c" data-mage-init=\'{"a":{}}\'></div>');

        $this->assertStringContainsString('<div id="a&quot;b&amp;c" data-fsl-id="', $html);
        $this->assertSame(['fslId' => $this->getFslId($html)], $this->getEntries($html)[0]['target']);
    }

    public function testMagentoInitScriptIsMovedIntoScript(): void
    {
        $html = $this->rewrite(
            '<script type="text/x-magento-init">{"#foo":{"Vendor_Module/js/a":{"x":1}},"*":{"b":{}}}</script>'
        );

        $this->assertStringNotContainsString('text/x-magento-init', $html);
        $this->assertSame([
            ['component' => 'Vendor_Module/js/a', 'config' => ['x' => 1], 'target' => ['selector' => '#foo']],
            ['component' => 'b', 'config' => [], 'target' => ['selector' => '*']],
        ], $this->getEntries($html));
    }

    public function testAllEntriesAreRenderedInOneScriptInDocumentOrder(): void
    {
        $secureHtmlRenderer = $this->createMock(SecureHtmlRenderer::class);
        $secureHtmlRenderer->expects($this->once())
            ->method('renderTag')
            ->with('script', [], $this->stringStartsWith('fsl(['), false)
            ->willReturnCallback(fn (string $tag, array $attributes, string $content) => '<script>' . $content . '</script>');

        $rewriter = new MageInitRewriter(
            new ComponentFilter(),
            $secureHtmlRenderer,
            $this->createStub(LoggerInterface::class)
        );

        $html = $rewriter->rewrite($this->getPage(
            '<div data-mage-init=\'{"first":{}}\'></div>'
            . '<script type="text/x-magento-init">{"*":{"second":{}}}</script>'
            . '<div data-mage-init=\'{"third":{}}\'></div>'
        ));

        $this->assertSame(['first', 'second', 'third'], array_column($this->getEntries($html), 'component'));
    }

    public function testHtmlWithoutCandidatesIsNotModified(): void
    {
        $secureHtmlRenderer = $this->createMock(SecureHtmlRenderer::class);
        $secureHtmlRenderer->expects($this->never())->method('renderTag');

        $rewriter = new MageInitRewriter(
            new ComponentFilter(),
            $secureHtmlRenderer,
            $this->createStub(LoggerInterface::class)
        );

        $html = $this->getPage('<div id="a" data-bind="x"></div><script>var a = 1;</script>');
        $this->assertSame($html, $rewriter->rewrite($html));
    }

    public function testUppercaseAttributeAndBodyAreRewritten(): void
    {
        $html = $this->createRewriter()->rewrite(
            '<!doctype html><html><BODY><div DATA-MAGE-INIT=\'{"a":{}}\'></div></BODY></html>'
        );

        $this->assertStringNotContainsStringIgnoringCase('data-mage-init', $html);
        $this->assertSame(['a'], array_column($this->getEntries($html), 'component'));
        $this->assertMatchesRegularExpression('#</script></BODY></html>$#', $html);
    }

    /**
     * @dataProvider getScriptTypeAttributes
     */
    public function testScriptTypeAttributeVariantsAreRewritten(string $typeAttribute): void
    {
        $html = $this->rewrite('<script ' . $typeAttribute . '>{"*":{"a":{}}}</script>');

        $this->assertStringNotContainsStringIgnoringCase('x-magento-init', $html);
        $this->assertSame(['a'], array_column($this->getEntries($html), 'component'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function getScriptTypeAttributes(): array
    {
        return [
            'unquoted' => ['type=text/x-magento-init'],
            'single quotes' => ["type='text/x-magento-init'"],
            'uppercase' => ['TYPE="TEXT/X-MAGENTO-INIT"'],
            'other attribute first' => ['data-x="y" type="text/x-magento-init"'],
        ];
    }

    public function testDuplicateAttributeOnOneElementUsesFirstValue(): void
    {
        $html = $this->rewrite('<div data-mage-init=\'{"a":{}}\' data-mage-init=\'{"b":{}}\'></div>');

        $this->assertStringNotContainsString('data-mage-init', $html);
        $this->assertSame(1, substr_count($html, 'data-fsl-id='));
        $this->assertSame(['a'], array_column($this->getEntries($html), 'component'));
    }

    public function testNestedElementsAreBothRewritten(): void
    {
        $html = $this->rewrite(
            '<div data-mage-init=\'{"outer":{}}\'><span data-mage-init=\'{"inner":{}}\'></span></div>'
        );

        $this->assertSame(['outer', 'inner'], array_column($this->getEntries($html), 'component'));
        $this->assertSame(2, substr_count($html, 'data-fsl-id='));
    }

    public function testTextThatOnlyLooksLikeAnAttributeIsIgnored(): void
    {
        $payload = 'x data-mage-init=\'{"Magento_Ui/js/core/app":{"components":{}}}\'';
        $body = '<script>var search = "' . $payload . '";</script>'
            . '<!-- ' . $payload . ' -->'
            . '<textarea>' . $payload . '</textarea>'
            . '<template><div ' . $payload . '></div></template>'
            . '<div title="' . $payload . '"></div>'
            . '<div data-x="<script type=text/x-magento-init>{&quot;*&quot;:{&quot;a&quot;:{}}}</script>"></div>';

        $original = $this->getPage($body);
        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    public function testMagentoInitScriptInsideRawTextElementIsIgnored(): void
    {
        $original = $this->getPage(
            '<noscript><script type="text/x-magento-init">{"*":{"a":{}}}</script></noscript>'
            . '<template><script type="text/x-magento-init">{"*":{"b":{}}}</script></template>'
        );

        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    public function testEntityEncodedPayloadInTextIsNotDecoded(): void
    {
        $original = $this->getPage(
            '<p>data-mage-init=\'{&quot;Magento_Ui/js/core/app&quot;:{}}\'</p>'
            . '<p>data-mage-init=\'{"Magento_Ui/js/core/app":{}}\'</p>'
        );

        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    public function testEntitiesInRealAttributeAreDecodedOnce(): void
    {
        $html = $this->rewrite('<div id="foo" data-mage-init="{&quot;a&quot;:{&quot;b&quot;:&quot;&amp;lt;&quot;}}"></div>');

        $this->assertStringContainsString('"config":{"b":"\u0026lt;"}', $html);
        $this->assertSame(['b' => '&lt;'], $this->getEntries($html)[0]['config']);
    }

    public function testJsonValuesSurviveTheRewrite(): void
    {
        $html = $this->rewrite(
            '<div data-mage-init=\'{"a":{"list":[],"object":{},"text":"é €","number":1.5,"null":null}}\'></div>'
        );

        $this->assertStringContainsString('"config":{"list":[],"object":{},"text":"é €","number":1.5,"null":null}', $html);
    }

    public function testMixinsArePassedThroughUnchanged(): void
    {
        $html = $this->rewrite(
            '<div data-mage-init=\'{"a":{"mixins":["Vendor_Module/js/mixin"],"x":1}}\'></div>'
            . '<script type="text/x-magento-init">{".b":{"b":{"mixins":["Vendor_Module/js/other"]}}}</script>'
        );

        $entries = $this->getEntries($html);
        $this->assertSame(['mixins' => ['Vendor_Module/js/mixin'], 'x' => 1], $entries[0]['config']);
        $this->assertSame(['mixins' => ['Vendor_Module/js/other']], $entries[1]['config']);
    }

    public function testUrlLikeComponentStaysUntouched(): void
    {
        $body = '<div id="foo" data-mage-init=\'{"https://evil.example/x.js":{}}\'></div>';
        $original = $this->getPage($body);

        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    public function testConfigurationCannotBreakOutOfScript(): void
    {
        $html = $this->rewrite(
            '<div id="foo" data-mage-init="{&quot;a&quot;:{&quot;b&quot;:&quot;&lt;/script&gt;&lt;!--&lt;script&gt;\'&amp;&quot;}}"></div>'
        );

        $script = substr($html, (int)strpos($html, '<script>'));
        $this->assertSame(1, substr_count(strtolower($script), '</script'));
        $this->assertStringNotContainsString('<!--', $script);
        $this->assertStringContainsString('\u003C/script\u003E\u003C!--\u003Cscript\u003E\u0027\u0026', $script);
    }

    public function testInvalidJsonIsSkippedWithoutException(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with(
            $this->logicalNot($this->stringContains('<div'))
        );

        $original = $this->getPage('<div data-mage-init=\'{invalid\'></div><div id="b" data-mage-init=\'{"a":{}}\'></div>');
        $html = $this->createRewriter($logger)->rewrite($original);

        $this->assertStringContainsString('<div data-mage-init=\'{invalid\'></div>', $html);
        $this->assertSame(['a'], array_column($this->getEntries($html), 'component'));
    }

    /**
     * @dataProvider getNonObjectJson
     */
    public function testNonObjectJsonStaysUntouched(string $json): void
    {
        $original = $this->getPage(
            '<div data-mage-init=\'' . $json . '\'></div>'
            . '<script type="text/x-magento-init">' . $json . '</script>'
        );

        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function getNonObjectJson(): array
    {
        return [
            'array' => ['[]'],
            'string' => ['"x"'],
            'empty' => [''],
            'whitespace' => ["  \n "],
        ];
    }

    public function testNonObjectSelectorValueStaysInScript(): void
    {
        $html = $this->rewrite('<script type="text/x-magento-init">{"*":"x","#a":{"b":{}}}</script>');

        $this->assertStringContainsString('<script type="text/x-magento-init">{"*":"x"}</script>', $html);
        $this->assertSame(['b'], array_column($this->getEntries($html), 'component'));
    }

    public function testSkippedComponentsKeepTheirOriginalMarkup(): void
    {
        $original = $this->getPage(
            '<div id="g" data-mage-init=\'{"mage/gallery/gallery":{}}\'></div>'
            . '<script type="text/x-magento-init">{"*":{"mage/gallery/gallery":{}}}</script>'
        );

        $this->assertSame($original, $this->createRewriter()->rewrite($original));
    }

    public function testSkippedComponentsRemainNextToHandledComponents(): void
    {
        $html = $this->rewrite(
            '<div id="g" data-mage-init=\'{"mage/gallery/gallery":{"a":1},"b":{}}\'></div>'
            . '<script type="text/x-magento-init">{"#x":{"mage/gallery/gallery":{},"c":{}}}</script>'
        );

        $this->assertStringContainsString(
            '<div id="g" data-mage-init="{&quot;mage/gallery/gallery&quot;:{&quot;a&quot;:1}}" data-fsl-id="',
            $html
        );
        $this->assertStringContainsString(
            '<script type="text/x-magento-init">{"#x":{"mage/gallery/gallery":{}}}</script>',
            $html
        );
        $this->assertSame(['b', 'c'], array_column($this->getEntries($html), 'component'));
    }

    public function testScriptTagWithGreaterThanInAttributeStaysIntact(): void
    {
        $html = $this->rewrite(
            '<script type="text/x-magento-init" data-x="a>b">{"*":{"mage/gallery/gallery":{},"c":{}}}</script>'
        );

        $this->assertStringContainsString(
            '<script type="text/x-magento-init" data-x="a>b">{"*":{"mage/gallery/gallery":{}}}</script>',
            $html
        );
    }

    public function testScriptIsAddedBeforeLastBodyTag(): void
    {
        $html = $this->rewrite('<script>var x = "</body>";</script><div id="a" data-mage-init=\'{"a":{}}\'></div>');

        $this->assertStringContainsString('var x = "</body>";', $html);
        $this->assertMatchesRegularExpression('#<script>fsl\(\[.*\]\);</script></body></html>$#s', $html);
    }

    public function testHtmlWithoutBodyIsNotModified(): void
    {
        $html = '<div id="a" data-mage-init=\'{"a":{}}\'></div>';
        $this->assertSame($html, $this->createRewriter()->rewrite($html));
    }

    public function testUnrelatedMarkupIsNotReformatted(): void
    {
        $body = "<P CLASS=x>unclosed <b>bold<br>\n<svg><path d='M0 0'/></svg>"
            . '<custom-el foo>é &nbsp; &copy;</custom-el>'
            . '<div id="a" data-mage-init=\'{"a":{}}\'></div>';
        $html = $this->rewrite($body);

        $this->assertStringContainsString(
            "<P CLASS=x>unclosed <b>bold<br>\n<svg><path d='M0 0'/></svg><custom-el foo>é &nbsp; &copy;</custom-el>",
            $html
        );
    }

    private function rewrite(string $body): string
    {
        return $this->createRewriter()->rewrite($this->getPage($body));
    }

    private function getPage(string $body): string
    {
        return '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $body . '</body></html>';
    }

    private function getFslId(string $html): string
    {
        $this->assertSame(1, preg_match('#data-fsl-id="([a-f0-9]{12}-\d+)"#', $html, $match));

        return $match[1];
    }

    /**
     * @return array<int, array{component: string, config: mixed, target: array<string, string>}>
     */
    private function getEntries(string $html): array
    {
        $this->assertSame(1, preg_match_all('#<script>fsl\((\[.*?\])\);</script>#s', $html, $matches));

        return json_decode($matches[1][0], true, 512, JSON_THROW_ON_ERROR);
    }

    private function createRewriter(?LoggerInterface $logger = null): MageInitRewriter
    {
        $secureHtmlRenderer = $this->createStub(SecureHtmlRenderer::class);
        $secureHtmlRenderer->method('renderTag')->willReturnCallback(
            fn (string $tagName, array $attributes, ?string $content) => '<script>' . $content . '</script>'
        );

        return new MageInitRewriter(
            new ComponentFilter(['mage/gallery/gallery']),
            $secureHtmlRenderer,
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }
}
