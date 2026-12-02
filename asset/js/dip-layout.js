/**
 * Move DIP package file trees into the theme right column beside item metadata.
 *
 * An item can hold several press packages (bags from more than one folder): each one's tree
 * goes into the column under a "Package 1", "Package 2" heading. A dump's disc contents keep
 * their tree beside their own gallery, as before.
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

    var trees = [contents];
    stack.querySelectorAll('.omeka-dip-package__contents').forEach(function (tree) {
        var pkg = tree.closest('.omeka-dip-package');
        if (tree !== contents && pkg && pkg.getAttribute('data-dip-kind') === 'package') {
            trees.push(tree);
        }
    });

    pane.classList.add('omeka-dip-package-pane');
    pane.innerHTML = '';
    trees.forEach(function (tree, i) {
        if (trees.length > 1) {
            var title = document.createElement('h3');
            title.className = 'omeka-dip-package-pane__title';
            // The tree's own top folder, right below, tells the packages apart.
            title.textContent = 'Package ' + (i + 1);
            pane.appendChild(title);
        }
        pane.appendChild(tree);
    });
    document.body.classList.add('omeka-dip-item-layout');
})();
