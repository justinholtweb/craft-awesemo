/**
 * Awesemo — control panel bootstrap, loaded on every CP page.
 *
 * A classic script (Craft emits plugin scripts as `<script defer>`), so it registers the field
 * control with the CP's Vue app and leaves the component itself to an ES module loaded on demand.
 * That module imports `vue` and `@craftcms/cp` through the CP's import map, which is why Awesemo
 * needs no build step on Craft 6 either.
 *
 * Published as `…/js/awesemo-cp.js`; the modules sit beside it under `…/modules/`. The `?v=`
 * cache-buster Craft adds to this script is carried over to them.
 */
(function () {
    'use strict';

    var script = document.currentScript;

    if (!script || !window.Cp || typeof window.Cp.booting !== 'function') {
        return;
    }

    var self = new URL(script.src, window.location.href);

    function moduleUrl(file) {
        var url = new URL('../modules/' + file, self);
        url.search = self.search;

        return url.href;
    }

    window.Awesemo = window.Awesemo || {};
    window.Awesemo.moduleUrl = moduleUrl;

    window.Cp.booting(function (app) {
        app.$components.register('awesemo:picker', function () {
            return import(moduleUrl('picker-control.js'));
        });
    });
})();
