// Tableau de bord : toutes les 30 secondes, relit les données en JSON et met la page à jour.
// Sans JavaScript, la page affiche les valeurs du moment où elle a été chargée.
// Totaux, montants formatés et présentation des états viennent du serveur : le script ne calcule rien.

var LIBELLES_ETATS = { libre: 'Libre', ouverte: 'Ouverte', comptee: 'Comptée', bloquee: 'Bloquée' };

// heure de la dernière mise à jour réussie, lue une fois dans la page au chargement
var derniereMiseAJour = null;

function ecrire(id, texte) {
    var element = document.getElementById(id);
    if (element) {
        element.textContent = texte === null ? '-' : texte;
    }
}

function mettreAJour(url) {
    // X-Requested-With : sans session, Symfony ne retient pas cette adresse comme page de retour après la connexion
    fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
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
                    var etiquette = document.getElementById('caisse-' + caisse.id + '-etat');
                    if (etiquette) {
                        etiquette.className = 'etiquette etat-' + caisse.etatCode;
                        etiquette.textContent = LIBELLES_ETATS[caisse.etatCode];
                    }
                    ecrire('caisse-' + caisse.id + '-tenue', caisse.tenue);
                    ecrire('caisse-' + caisse.id + '-theorique', caisse.theorique);
                    ecrire('caisse-' + caisse.id + '-total', caisse.total);
                });
            });

            ecrire('total-jour', donnees.totaux.jour);
            ecrire('total-veille', donnees.totaux.veille);
            ecrire('detail-veille', donnees.totaux.veilleIncomplete ? 'Une journée n\'est pas encore clôturée' : 'Montants figés à la clôture');
            ecrire('sessions-bloquees', String(donnees.totaux.sessionsBloquees));
            var carteBloquees = document.getElementById('carte-bloquees');
            if (carteBloquees) {
                carteBloquees.classList.toggle('chiffre-alerte', donnees.totaux.sessionsBloquees > 0);
            }

            derniereMiseAJour = donnees.miseAJourTexte;
            ecrire('mise-a-jour', derniereMiseAJour);
        })
        .catch(function () {
            // session expirée ou serveur injoignable : on garde les dernières valeurs affichées
            ecrire('mise-a-jour', derniereMiseAJour + ' (échec de la dernière mise à jour)');
        });
}

document.addEventListener('DOMContentLoaded', function () {
    var tableau = document.getElementById('tableau-de-bord');
    if (!tableau) {
        return;
    }

    var url = tableau.dataset.url;
    derniereMiseAJour = tableau.dataset.miseAJour;
    setInterval(function () {
        mettreAJour(url);
    }, 30000);
});
