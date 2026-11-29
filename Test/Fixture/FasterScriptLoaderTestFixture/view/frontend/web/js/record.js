define([], function () {
    'use strict';

    return function (config, element) {
        var log = window.fslFixtureLog = window.fslFixtureLog || [];

        log.push({name: config.name, config: config, hasElement: !!element});

        if (element) {
            element.dataset.fslInitCount = String(Number(element.dataset.fslInitCount || 0) + 1);
            element.dataset.fslConfig = JSON.stringify(config);
        }
    };
});
