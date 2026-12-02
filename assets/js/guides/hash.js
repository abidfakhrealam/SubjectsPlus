/**
 *
 * Handles the behaviour of hashes
 *
 * @author little9 (Jamie Little)
 *
 */
$(document).ready(function() {
    if (window.location.hash.indexOf('tabs') > -1) {
        $("input[aria-controls='" + window.location.hash + "']").trigger('click');
    }

    $('.ui-tabs-nav li').on('click', function () {
        var panel = $(this).attr('aria-controls') || $(this).children('a').attr('aria-controls');
        if (panel) window.location.hash = panel;
    });
});
