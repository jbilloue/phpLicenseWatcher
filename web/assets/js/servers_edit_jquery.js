let count_reserved_checked = $('#count_reserved').prop('checked');

function crt_checkbox() {
    if ($('#license_manager').val() != "flexlm") {
        $('#count_reserved').prop('checked', true);
        $('#count_reserved').prop('disabled', true);
        $('#count_reserved_label').css('color', "#9aa7b8");
    } else {
        $('#count_reserved').prop('checked', count_reserved_checked);
        $('#count_reserved').prop('disabled', false);
        $('#count_reserved_label').css('color', "inherit");
    }
}

$('document').ready(crt_checkbox);

$('#license_manager').change(crt_checkbox);

$('#count_reserved').change(function() {
    count_reserved_checked = $('#count_reserved').prop('checked');
});

$('#delete-button').click(function() {
    let server_name = $('#server_name').val();
    let server_label = $('#server_label').val();
    let server_id = $('#server_id').val();
    let msg = "Supprimer " + server_name + " (" + server_label + ")\n";
    msg += "*** L'HISTORIQUE D'UTILISATION DE TOUTES SES FONCTIONNALITÉS SERA EFFACÉ\n";
    msg += "*** CETTE ACTION EST IRRÉVERSIBLE";
    if (confirm(msg)) {
        $('#delete-server').attr('name', "delete_id");
        $('#delete-server').attr('value', server_id);
        $('form').submit();
    }
});
