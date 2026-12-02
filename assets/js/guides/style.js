/**
 * Style changes that are triggered with js. 
 * 
 * @constructor style
 * 
 * 
 */

function style() {
	"use strict";

    var myStyle = {
        settings: {
            globalHeader: $("#header, #subnavcontainer")       
        },
        strings: {
        },
        bindUiActions: function () {
        	myStyle.hideControlHeader();
        },
        init: function () {
            // 4.8: the staff menu stays visible unless the person hid it (remembered per browser)
            var hidden = false;
            try { hidden = window.localStorage.getItem('sp.guide.staffMenu') === 'hidden'; } catch (e) { hidden = false; }
            myStyle.setHeader(!hidden);
            myStyle.fixFlashFOUC();
            myStyle.bindUiActions();
        },
        fixFlashFOUC: function () {
            $(".guidewrapper").css("display", "inline-block");
            $("#main-options").css("display", "block");
        },
        setHeader: function (show) {
            myStyle.settings.globalHeader.toggle(show);
            var label = show ? 'Hide the staff menu' : 'Show the staff menu';
            $('#hide_header').attr({ 'aria-expanded': String(show), 'aria-label': label, title: label });
            $(document).trigger('sp:guide-layout');
        },
        hideControlHeader : function () {
            $('#hide_header').on('click', function () {
                var show = !$('#header').is(':visible');
                myStyle.setHeader(show);
                try { window.localStorage.setItem('sp.guide.staffMenu', show ? 'shown' : 'hidden'); } catch (e) { /* private mode */ }
            });
        }
    };
    return myStyle;
}