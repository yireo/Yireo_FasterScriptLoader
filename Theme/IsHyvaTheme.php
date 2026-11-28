<?php declare(strict_types=1);

namespace Yireo\FasterScriptLoader\Theme;

use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;

class IsHyvaTheme
{
    private const MAX_DEPTH = 20;

    public function __construct(
        private readonly DesignInterface $design
    ) {
    }

    public function execute(): bool
    {
        $theme = $this->design->getDesignTheme();
        for ($depth = 0; $theme instanceof ThemeInterface && $depth < self::MAX_DEPTH; $depth++) {
            if (str_starts_with((string)$theme->getCode(), 'Hyva/')) {
                return true;
            }

            $theme = $theme->getParentTheme();
        }

        return false;
    }
}
