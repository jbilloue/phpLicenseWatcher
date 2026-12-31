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

    var seconds = Number($('#overview').data('refresh'));
    if (seconds > 0) window.setInterval(function() { window.location.reload(); }, seconds * 1000);
});
