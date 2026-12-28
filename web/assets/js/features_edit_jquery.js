$('#delete-button').on('click', function() {
    var name = $('#name').val();
    if (confirm("Supprimer \"" + name + "\" ?\n*** TOUT SON HISTORIQUE D'UTILISATION SERA EFFACÉ\n*** CETTE ACTION EST IRRÉVERSIBLE")) {
        $('input[name="delete-feature"]').val("1");
        $('form').submit();
    }
});
