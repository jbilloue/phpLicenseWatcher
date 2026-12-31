$(function() {
    function select($row) {
        var id = $row.data('license');
        if (!id) return;
        $('tr.selected').removeClass('selected');
        $row.addClass('selected');
        $('#chart-title').text($row.data('title') + ", dernières 24 h");
        $('#chart-link').attr('href', phplwBase + '/monitor_detail.php?license=' + id);
        $('#chart-panel').prop('hidden', false);
        drawUsageChart(document.getElementById('overview-chart'), id, 'day', Number($row.data('max')));
        try { sessionStorage.setItem('phplw_selected', id); } catch (e) {}
    }

    var saved = null, filter = "";
    try {
        saved = sessionStorage.getItem('phplw_selected');
        filter = sessionStorage.getItem('phplw_filter') || "";
    } catch (e) {}

    var $rows = $('tr.selectable');
    var $first = $rows.filter('[data-license="' + Number(saved) + '"]').first();
    select($first.length ? $first : $rows.first());

    $rows.on('click keydown', function(e) {
        if (e.type === 'click' || e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            select($(this));
        }
    });

    var $input = $('input[data-filter]');
    $input.on('input', function() {
        try { sessionStorage.setItem('phplw_filter', $input.val()); } catch (e) {}
    });
    if (filter) $input.val(filter).trigger('input');

    // Result of the last query, kept across the reload that shows its figures.
    try {
        var done = JSON.parse(sessionStorage.getItem('phplw_poll'));
        sessionStorage.removeItem('phplw_poll');
        if (done) $('.poll-result[data-server="' + Number(done.id) + '"]').text(done.message);
    } catch (e) {}

    $('button.poll').on('click', function() {
        var $button = $(this), id = Number($button.data('server'));
        var $result = $('.poll-result[data-server="' + id + '"]');
        $button.prop('disabled', true).text('Interrogation…');
        $result.text('');
        $.post(phplwBase + '/poll.php', {server: id}).done(function(data) {
            try { sessionStorage.setItem('phplw_poll', JSON.stringify({id: id, message: data.message})); } catch (e) {}
            window.location.reload();
        }).fail(function(xhr) {
            $button.prop('disabled', false).text('Interroger');
            $result.text((xhr.responseJSON && xhr.responseJSON.message) || "Échec de l'interrogation.");
        });
    });

    var seconds = Number($('#overview').data('refresh'));
    if (seconds > 0) window.setInterval(function() { window.location.reload(); }, seconds * 1000);
});
