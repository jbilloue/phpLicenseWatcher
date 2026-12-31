// Behaviour shared by every page.  Served locally (no inline script: see CSP).

// URL prefix of the application, e.g. "/phplw" or "".
var phplwBase = $('meta[name="app-base"]').attr("content") || "";
$.ajaxSetup({beforeSend: function(xhr, settings) {
    // Send the CSRF token with same-origin state changing requests only.
    if (settings.type !== "GET" && !this.crossDomain) {
        xhr.setRequestHeader("X-CSRF-Token", $('meta[name="csrf-token"]').attr("content"));
    }
}});

$(document).on('click', '.alert .close', function() {
    $(this).closest('.alert').remove();
});

// Row filter: <input data-filter="#table">.  A row without the "group" class
// belongs to the previous "group" row (user lines under a feature).
$(document).on('input', 'input[data-filter]', function() {
    var needle = $(this).val().trim().toLowerCase();
    $($(this).data('filter')).each(function() {
        var $rows = $(this).find('tr').filter(function() { return $(this).children('td').length > 0; });
        var groups = [];
        $rows.each(function() {
            if ($(this).hasClass('group') || groups.length === 0) groups.push([]);
            groups[groups.length - 1].push(this);
        });
        $.each(groups, function(i, rows) {
            $(rows).toggle($(rows).text().toLowerCase().indexOf(needle) !== -1);
        });
    });
});
