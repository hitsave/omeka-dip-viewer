/**
 * Move DIP package file trees into the theme right column beside item metadata.
 *
 * Only the first tree moves: a dump's disc contents keep their tree beside their own gallery, and
 * an item with several press packages keeps each tree inside its "Package N of M" section.
 */
(function () {
    'use strict';

    if (!document.body.classList.contains('item') || !document.body.classList.contains('resource')) {
        return;
    }

    var stack = document.querySelector('.stack');
    if (!stack) {
        return;
    }

    // Several press packages: each tree stays in its own package section, beside that package's
    // images and documents (site-item.css), instead of all trees stacking up in the column.
    var numbered = Array.prototype.slice.call(stack.querySelectorAll('.omeka-dip-package--numbered'));
    if (numbered.length) {
        orderPackages(numbered);
        // The theme's default item page has no right column, only a 2/3-wide main column: give
        // the package sections (files left, file list right) the full width.
        if (!stack.querySelector('.right-sidebar')) {
            document.body.classList.add('omeka-dip-packages-wide');
        }
        return;
    }

    // Intended: mediaList in theme full_width_main. Prod may still embed media in .media-embeds inside main.
    var contents =
        stack.querySelector('.full-width-main .omeka-dip-package__contents') ||
        stack.querySelector('.media-embeds .omeka-dip-package__contents') ||
        stack.querySelector('.main-with-sidebar .omeka-dip-package__contents');
    var grid = stack.querySelector('.grid-x');
    var main = stack.querySelector('.main-with-sidebar');
    if (!contents || !grid || !main) {
        return;
    }

    var pane = stack.querySelector('.right-sidebar');
    if (!pane) {
        pane = document.createElement('div');
        pane.className = 'right-sidebar cell medium-4';
        grid.appendChild(pane);
    }

    pane.classList.add('omeka-dip-package-pane');
    pane.innerHTML = '';
    pane.appendChild(contents);
    document.body.classList.add('omeka-dip-item-layout');

    /**
     * Show numbered packages oldest first (Package 1, 2, ...). The theme's mediaEmbeds block
     * renders them in Omeka's stored media order, which can list a newer package first. The note
     * about the packages goes above Package 1.
     */
    function orderPackages(packages) {
        // mediaEmbeds wraps each media in div.media-render; move the wrapper, not just the package.
        var unit = function (pkg) {
            var up = pkg.parentNode;
            return up && up.classList && up.classList.contains('media-render') ? up : pkg;
        };
        var parent = unit(packages[0]).parentNode;
        var sameParent = packages.every(function (pkg) {
            return unit(pkg).parentNode === parent;
        });
        var number = function (pkg) {
            return parseInt(pkg.getAttribute('data-dip-package-number') || '0', 10);
        };
        var sorted = packages.slice().sort(function (a, b) {
            return number(a) - number(b);
        });
        if (sameParent) {
            var marker = document.createComment('dip-packages');
            parent.insertBefore(marker, unit(packages[0]));
            sorted.forEach(function (pkg) {
                parent.insertBefore(unit(pkg), marker);
            });
            parent.removeChild(marker);
        }
        var summary = stack.querySelector('.omeka-dip-package-summary');
        if (summary && sorted[0].parentNode) {
            sorted[0].parentNode.insertBefore(summary, sorted[0]);
        }
    }
})();
