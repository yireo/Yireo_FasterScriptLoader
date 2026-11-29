# The Playwright tests need the fixture module Yireo_FasterScriptLoaderTestFixture, which renders data-mage-init and text/x-magento-init cases
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Test/Fixture/FasterScriptLoaderTestFixture
  composer require -n -- yireo/magento2-faster-script-loader:@dev yireo/magento2-faster-script-loader-test-fixture:@dev
  ;;
esac
