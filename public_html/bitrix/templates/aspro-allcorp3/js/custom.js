/*
You can use this file with your scripts.
It will not be overwritten when you upgrade solution.
*/


(function () {
    const selector =
        '.blog-list.blog-list-template ' +
        '.blog-list__item-image-wrapper--TOP';

    function updateImageRatios() {
        document.querySelectorAll(selector).forEach(function (wrapper) {
            const element = wrapper.querySelector('.blog-list__item-image');

            if (!element) return;

            let url = element.getAttribute('data-bg');

            if (!url) {
                const background = element.style.backgroundImage;
                const match = background.match(
                    /url\(\s*["']?(.*?)["']?\s*\)/
                );

                url = match ? match[1] : '';
            }

            if (!url || wrapper.dataset.ratioSource === url) return;

            wrapper.dataset.ratioSource = url;

            const image = new Image();

            image.onload = function () {
                if (
                    wrapper.dataset.ratioSource === url &&
                    image.naturalWidth &&
                    image.naturalHeight
                ) {
                    wrapper.style.setProperty(
                        '--article-image-ratio',
                        image.naturalWidth + ' / ' + image.naturalHeight
                    );
                }
            };

            image.onerror = function () {
                delete wrapper.dataset.ratioSource;
            };

            image.src = url;
        });
    }

    function init() {
        updateImageRatios();

        // Поддержка карточек, добавляемых через AJAX.
        const observer = new MutationObserver(function (mutations) {
            if (mutations.some(function (mutation) {
                return mutation.addedNodes.length > 0;
            })) {
                updateImageRatios();
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();