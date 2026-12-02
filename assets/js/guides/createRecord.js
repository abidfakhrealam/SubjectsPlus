/**
 * Created by jlittle on 3/23/16.
 */

var createRecord = {
    options : {
      notifyElement : '.notify'
    },
    insertRecord : function(record, callback) {
        // Never report success or clear the editor before the server confirms insertion.
        return $.ajax({
            url: '../records/insert_record.php',
            type: 'POST',
            data: JSON.stringify(record),
            dataType: 'text'
        }).done(function(payload) {
            var res;
            try {
                res = typeof payload === 'string' ? JSON.parse(payload) : payload;
            } catch (error) {
                createRecord.insertNotify('The server returned an invalid response. Your draft is preserved; check the records list before retrying.');
                return;
            }
            if (!res || res.response === 'error' || !res.record_id || !res.record) {
                createRecord.insertNotify('The record was not saved. Your draft has been preserved.');
                return;
            }
            // Use DOM APIs rather than concatenating untrusted title/URL into HTML.
            var link = $('<a>').attr({target: '_blank', rel: 'noopener noreferrer'}).text(record.title);
            if (typeof res.response === 'string' && /^(https?:\/\/|\/[^\/])/.test(res.response)) {
                link.attr('href', res.response);
            }
            $(createRecord.options.notifyElement).empty().append(link);
            if (typeof callback === 'function') callback(res);
        }).fail(function() {
            createRecord.insertNotify('Save status is uncertain. Your draft is preserved; check the records list before retrying to avoid duplicates.');
        });
    },
    insertNotify : function(notification) {
        console.log("Insert notification");
        $(createRecord.options.notifyElement).text(notification);
    }
};
