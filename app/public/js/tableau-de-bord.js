// Tableau de bord : toutes les 30 secondes, relit les données en JSON et met la page à jour.
// Sans JavaScript, la page affiche les valeurs du moment où elle a été chargée.

function ecrire(id, texte) {
    var element = document.getElementById(id);
    if (element) {
        element.textContent = texte === null ? '-' : texte;
    }
}

function mettreAJour(url) {
    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (reponse) {
            if (!reponse.ok) {
                throw new Error('Réponse ' + reponse.status);
            }
            return reponse.json();
        })
        .then(function (donnees) {
            donnees.boutiques.forEach(function (boutique) {
                ecrire('boutique-' + boutique.id + '-jour', boutique.chiffreDuJour);
                ecrire('boutique-' + boutique.id + '-veille', boutique.chiffreDeLaVeille);

                boutique.caisses.forEach(function (caisse) {
                    ecrire('caisse-' + caisse.id + '-etat', caisse.etat);
                    ecrire('caisse-' + caisse.id + '-theorique', caisse.theorique);
                    ecrire('caisse-' + caisse.id + '-total', caisse.total);
                });
            });
            ecrire('mise-a-jour', donnees.miseAJour);
        })
        .catch(function () {
            // session expirée ou serveur injoignable : on garde les dernières valeurs affichées
            ecrire('mise-a-jour', document.getElementById('mise-a-jour').textContent.replace(/ \(.*\)$/, '') + ' (échec de la dernière mise à jour)');
        });
}

document.addEventListener('DOMContentLoaded', function () {
    var tableau = document.getElementById('tableau-de-bord');
    if (!tableau) {
        return;
    }

    var url = tableau.dataset.url;
    setInterval(function () {
        mettreAJour(url);
    }, 30000);
});
