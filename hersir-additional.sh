#!/bin/bash
# Install the fixture module Yireo_FasterScriptLoaderTestFixture, needed by the Playwright tests (never in production)
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-faster-script-loader-test-fixture path "$MODULE_DIR/Test/Fixture/FasterScriptLoaderTestFixture"
composer show yireo/magento2-faster-script-loader-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-faster-script-loader-test-fixture:@dev
bin/magento module:enable Yireo_FasterScriptLoaderTestFixture
