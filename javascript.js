document.addEventListener("DOMContentLoaded", function () {
    const verwijderFormulieren = document.querySelectorAll(".verwijder-form");

    verwijderFormulieren.forEach(function (formulier) {
        formulier.addEventListener("submit", function (event) {
            const bevestigen = confirm(
                "Weet je zeker dat je deze taak wilt verwijderen?"
            );

            if (!bevestigen) {
                event.preventDefault();
            }
        });
    });
});