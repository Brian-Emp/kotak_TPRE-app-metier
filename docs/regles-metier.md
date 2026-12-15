# Règles métier et base légale

| Règle | Ce qu'elle dit | Texte | Dans Kotak |
|---|---|---|---|
| RM-01 | Une vente ne se modifie pas et ne se supprime pas. On la corrige par une annulation. | Art. 286, I, 3° bis du CGI : inaltérabilité, sécurisation, conservation et archivage des données de caisse. Amende de 7 500 € : art. 1770 duodecies du CGI. | Compte MySQL sans UPDATE ni DELETE sur le journal, chaîne SHA-256, annulation par opération inverse. |
| RM-02 | Une seule session ouverte par caisse, et par caissier. | Règle interne. | Contrôle dans le service et index unique en base. |
| RM-03 | Pas de clôture sans comptage. Un écart au-dessus du seuil bloque la session. | Règle interne. | Session bloquée tant que l'écart n'est pas justifié. |
| RM-04 | La journée ne se clôture que si toutes les sessions sont clôturées. | Règle interne. | Refus avec la liste des sessions en cause. |
| RM-05 | Le taux de TVA dépend de la catégorie du produit et du mode de consommation. | Art. 278-0 bis du CGI (5,5 %), art. 279 du CGI (10 %), art. 278 du CGI (20 %). | Table catégorie × mode, taux recopié sur la ligne de vente. |
| RM-06 | Aucune donnée ne passe d'un client à l'autre. Un responsable ne voit que sa boutique. | Art. 32 du RGPD : sécurité des données. | Voter par organisation, réponse 404 hors périmètre. |
| RM-07 | Personne ne justifie son propre écart. | Règle interne. | Refus si l'auteur du comptage est aussi l'auteur de la justification. |
| RM-08 | Les données d'encaissement sont gardées au moins 6 ans. | Art. L102 B du Livre des procédures fiscales. | Aucune purge, sauvegarde chaque soir. |

## Taux de TVA appliqués

| Produit | À emporter | Sur place |
|---|---|---|
| Pain, viennoiserie, pâtisserie | 5,5 % | 10 % |
| Produits alimentaires bruts | 5,5 % | 10 % |
| Sandwich, plat préparé à manger tout de suite | 10 % | 10 % |
| Boisson sans alcool en bouteille fermée | 5,5 % | 5,5 % |
| Boisson servie (gobelet, tasse) | 10 % | 10 % |
| Boisson alcoolisée | 20 % | 20 % |

La loi ne regarde pas où le produit est vendu, mais s'il est mangé tout de suite ou plus tard. Un sandwich est donc à 10 % même à emporter.

## Liens

- Logiciels de caisse : https://bofip.impots.gouv.fr/bofip/10691-PGP
- Obligation d'un système de caisse : https://www.impots.gouv.fr/actualite/obligation-dutiliser-un-logiciel-de-comptabilite-ou-de-gestion-ou-un-systeme-de-caisse
- Amende : https://bofip.impots.gouv.fr/bofip/11316-PGP.html/identifiant%3DBOI-CF-COM-20-60-20201230
- Conservation 6 ans : https://bofip.impots.gouv.fr/bofip/645-PGP.html/identifiant=BOI-CF-COM-10-10-30-20250903
- TVA des produits alimentaires : https://bofip.impots.gouv.fr/bofip/2033-PGP
- Fiche service-public F22399 : https://www.service-public.fr/professionnels-entreprises/vosdroits/F22399
