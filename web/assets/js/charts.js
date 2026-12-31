// Usage curves drawn with the local copy of Chart.js.
var phplwCharts = {};

function drawUsageChart(canvas, licenseId, range, max) {
    $.getJSON(phplwBase + '/graph_data.php', {license: licenseId, range: range}).done(function(data) {
        var datasets = [{label: "Utilisées", data: data.values, borderColor: '#5aa7f0',
                         backgroundColor: 'rgba(90,167,240,0.15)', fill: true, pointRadius: 0,
                         pointHitRadius: 8, borderWidth: 2}];
        if (max > 0) {
            datasets.push({label: "Disponibles", data: data.values.map(function() { return max; }),
                           borderColor: '#f0a04b', borderDash: [6, 6], pointRadius: 0, borderWidth: 1});
        }

        if (phplwCharts[canvas.id]) phplwCharts[canvas.id].destroy();
        phplwCharts[canvas.id] = new Chart(canvas, {
            type: 'line',
            data: {labels: data.labels, datasets: datasets},
            options: {
                maintainAspectRatio: false, animation: false,
                interaction: {mode: 'index', intersect: false},
                scales: {
                    x: {ticks: {color: '#9aa7b8', maxTicksLimit: 12}, grid: {color: '#232c3a'}},
                    y: {beginAtZero: true, ticks: {color: '#9aa7b8', precision: 0}, grid: {color: '#232c3a'}}
                },
                plugins: {legend: {labels: {color: '#e6ebf2'}}}
            }
        });
    });
}

$(function() {
    // Charts declared in the page: <canvas data-license="1" data-range="week">
    $('canvas[data-range]').each(function() {
        drawUsageChart(this, $(this).data('license'), $(this).data('range'), 0);
    });
});
