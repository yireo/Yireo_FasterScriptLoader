define(['jquery', 'Yireo_FasterScriptLoaderTestFixture/js/record'], function ($, record) {
    'use strict';

    $.fn['Yireo_FasterScriptLoaderTestFixture/js/plugin'] = function (config) {
        return this.each(function () {
            record(config, this);
        });
    };
});
