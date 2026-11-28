<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Test\Unit\Theme;

use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\TestCase;
use Yireo\FasterScriptLoader\Theme\IsHyvaTheme;

class IsHyvaThemeTest extends TestCase
{
    /**
     * @dataProvider getThemeChains
     * @param string[] $codes
     */
    public function testThemeChainIsDetected(array $codes, bool $expected): void
    {
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createThemeChain($codes));

        $this->assertSame($expected, (new IsHyvaTheme($design))->execute());
    }

    /**
     * @return array<string, array{0: string[], 1: bool}>
     */
    public static function getThemeChains(): array
    {
        return [
            'hyva default' => [['Hyva/default'], true],
            'hyva csp' => [['Hyva/default-csp'], true],
            'child of hyva' => [['Vendor/child', 'Hyva/default'], true],
            'grandchild of hyva' => [['Vendor/grandchild', 'Vendor/child', 'Hyva/reset'], true],
            'luma' => [['Magento/luma', 'Magento/blank'], false],
            'hyva-like name' => [['Vendor/Hyva', 'Hyvatheme/default'], false],
            'empty code' => [[''], false],
        ];
    }

    public function testCircularThemeChainEnds(): void
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn('Vendor/loop');
        $theme->method('getParentTheme')->willReturn($theme);

        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        $this->assertFalse((new IsHyvaTheme($design))->execute());
    }

    /**
     * @param string[] $codes
     */
    private function createThemeChain(array $codes): ?ThemeInterface
    {
        $parent = null;
        foreach (array_reverse($codes) as $code) {
            $theme = $this->createStub(ThemeInterface::class);
            $theme->method('getCode')->willReturn($code);
            $theme->method('getParentTheme')->willReturn($parent);
            $parent = $theme;
        }

        return $parent;
    }
}
