(function () {
    'use strict';

    function initChristmasEffects() {
        if (document.querySelector('.ah-snow-layer')) return;

        var reduceMotion = window.matchMedia &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var snowLayer = document.createElement('div');
        snowLayer.className = 'ah-snow-layer';
        snowLayer.setAttribute('aria-hidden', 'true');

        var lightsLayer = document.createElement('div');
        lightsLayer.className = 'ah-christmas-lights';
        lightsLayer.setAttribute('aria-hidden', 'true');

        if (!reduceMotion) {
            var snowCount = window.innerWidth < 640 ? 24 : 48;
            var snowSymbols = ['❄', '❅', '❆'];

            for (var i = 0; i < snowCount; i++) {
                var flake = document.createElement('span');
                flake.className = 'ah-snowflake';
                flake.textContent = snowSymbols[Math.floor(Math.random() * snowSymbols.length)];

                flake.style.setProperty('--snow-left', (Math.random() * 100) + 'vw');
                flake.style.setProperty('--snow-size', (8 + Math.random() * 13) + 'px');
                flake.style.setProperty('--snow-opacity', (0.35 + Math.random() * 0.55).toFixed(2));
                flake.style.setProperty('--snow-duration', (9 + Math.random() * 13) + 's');
                flake.style.setProperty('--snow-delay', (-Math.random() * 20) + 's');
                flake.style.setProperty('--snow-drift', ((Math.random() * 100) - 50) + 'px');

                snowLayer.appendChild(flake);
            }
        }

        var bulbColors = ['#ef4444', '#22c55e', '#fbbf24', '#60a5fa'];
        var bulbCount = window.innerWidth < 640 ? 12 : 22;

        for (var j = 0; j < bulbCount; j++) {
            var bulb = document.createElement('span');
            bulb.className = 'ah-christmas-bulb';
            bulb.style.setProperty('--bulb-left', ((j / Math.max(1, bulbCount - 1)) * 100) + '%');
            bulb.style.setProperty('--bulb-color', bulbColors[j % bulbColors.length]);
            bulb.style.setProperty('--bulb-delay', (Math.random() * 1.8) + 's');
            lightsLayer.appendChild(bulb);
        }

        document.body.appendChild(snowLayer);
        document.body.appendChild(lightsLayer);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initChristmasEffects, { once: true });
    } else {
        initChristmasEffects();
    }
})();
