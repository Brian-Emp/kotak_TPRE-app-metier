<?php

namespace App\Controller;

use App\Entity\Vente;
use App\Enum\ModeConsommation;
use App\Enum\MoyenPaiement;
use App\Enum\TypeMouvement;
use App\Exception\RegleMetierException;
use App\Repository\ProduitRepository;
use App\Repository\VenteRepository;
use App\Service\AnnulationVente;
use App\Service\AuthentificationCaisse;
use App\Service\EnregistrementMouvement;
use App\Service\EnregistrementVente;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

// API appelée par la caisse externe : pas de connexion web, l'accès se fait par le jeton de la caisse.
// Aucune route de modification ni de suppression du journal (RM-01).
#[Route('/api')]
#[IsGranted('PUBLIC_ACCESS')]
final class ApiController extends AbstractController
{
    #[Route('/produits', name: 'api_produits', methods: ['GET'])]
    public function produits(Request $request, AuthentificationCaisse $authentification, ProduitRepository $produitRepository): JsonResponse
    {
        $caisse = $authentification->caisseDepuisEntete($request->headers->get('Authorization'));

        $produits = [];
        foreach ($produitRepository->findActifsParBoutique($caisse->getBoutique()) as $produit) {
            $produits[] = [
                'id' => (string) $produit->getId(),
                'libelle' => $produit->getLibelle(),
                'prixTtc' => $produit->getPrixTtc(),
                'rayon' => $produit->getRayon()->getLibelle(),
            ];
        }

        return $this->json($produits);
    }

    #[Route('/ventes', name: 'api_vente', methods: ['POST'])]
    public function vente(Request $request, AuthentificationCaisse $authentification, EnregistrementVente $enregistrementVente): JsonResponse
    {
        $caisse = $authentification->caisseDepuisEntete($request->headers->get('Authorization'));
        $donnees = $this->lireJson($request);

        $mode = is_string($donnees['mode'] ?? null) ? ModeConsommation::tryFrom($donnees['mode']) : null;
        if ($mode === null) {
            throw new RegleMetierException('Mode de consommation invalide (sur_place ou a_emporter).');
        }

        $paiement = is_string($donnees['moyenPaiement'] ?? null) ? MoyenPaiement::tryFrom($donnees['moyenPaiement']) : null;
        if ($paiement === null) {
            throw new RegleMetierException('Moyen de paiement invalide (especes, carte ou titre_restaurant).');
        }

        if (!is_array($donnees['lignes'] ?? null)) {
            throw new RegleMetierException('La liste des lignes est obligatoire.');
        }

        $lignes = [];
        foreach ($donnees['lignes'] as $ligne) {
            if (!is_array($ligne)) {
                throw new RegleMetierException('Chaque ligne doit contenir un produit et une quantité.');
            }
            $lignes[] = [$ligne['produit'] ?? null, $ligne['quantite'] ?? null];
        }

        $vente = $enregistrementVente->enregistrer($caisse, $mode, $paiement, $lignes);

        return $this->json($this->venteEnTableau($vente), 201);
    }

    #[Route('/ventes/{id}/annulation', name: 'api_annulation', methods: ['POST'])]
    public function annulation(string $id, Request $request, AuthentificationCaisse $authentification, VenteRepository $venteRepository, AnnulationVente $annulationVente): JsonResponse
    {
        $caisse = $authentification->caisseDepuisEntete($request->headers->get('Authorization'));
        $donnees = $this->lireJson($request);

        // pas d'utilisateur connecté ici : c'est le service qui vérifie que la vente est de la même boutique
        $vente = Uuid::isValid($id) ? $venteRepository->find(Uuid::fromString($id)) : null;
        if ($vente === null) {
            throw new RegleMetierException('Vente introuvable.', 404);
        }

        $motif = is_string($donnees['motif'] ?? null) ? $donnees['motif'] : '';
        $annulation = $annulationVente->annuler($caisse, $vente, $motif);

        return $this->json($this->venteEnTableau($annulation), 201);
    }

    #[Route('/mouvements', name: 'api_mouvement', methods: ['POST'])]
    public function mouvement(Request $request, AuthentificationCaisse $authentification, EnregistrementMouvement $enregistrementMouvement): JsonResponse
    {
        $caisse = $authentification->caisseDepuisEntete($request->headers->get('Authorization'));
        $donnees = $this->lireJson($request);

        $type = is_string($donnees['type'] ?? null) ? TypeMouvement::tryFrom($donnees['type']) : null;
        if ($type === null) {
            throw new RegleMetierException('Type de mouvement invalide (appoint ou prelevement).');
        }

        if (!is_int($donnees['montant'] ?? null)) {
            throw new RegleMetierException('Le montant doit être un nombre entier de centimes.');
        }

        $motif = is_string($donnees['motif'] ?? null) ? $donnees['motif'] : '';
        $mouvement = $enregistrementMouvement->enregistrer($caisse, $type, $donnees['montant'], $motif);

        return $this->json([
            'id' => (string) $mouvement->getId(),
            'horodatage' => $mouvement->getHorodatage()->format(\DateTimeInterface::ATOM),
            'type' => $mouvement->getType()->value,
            'montant' => $mouvement->getMontant(),
            'motif' => $mouvement->getMotif(),
        ], 201);
    }

    private function lireJson(Request $request): array
    {
        try {
            $donnees = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RegleMetierException('Le corps de la requête n\'est pas un JSON valide.', 400);
        }

        if (!is_array($donnees)) {
            throw new RegleMetierException('Le corps de la requête doit être un objet JSON.', 400);
        }

        return $donnees;
    }

    private function venteEnTableau(Vente $vente): array
    {
        $lignes = [];
        foreach ($vente->getLignes() as $ligne) {
            $lignes[] = [
                'produit' => (string) $ligne->getProduit()->getId(),
                'libelle' => $ligne->getLibelle(),
                'rayon' => $ligne->getRayonLibelle(),
                'quantite' => $ligne->getQuantite(),
                'prixUnitaireTtc' => $ligne->getPrixUnitaireTtc(),
                'tauxValeur' => $ligne->getTauxValeur(),
                'montantTtc' => $ligne->getMontantTtc(),
                'montantTva' => $ligne->getMontantTva(),
            ];
        }

        return [
            'id' => (string) $vente->getId(),
            'horodatage' => $vente->getHorodatage()->format(\DateTimeInterface::ATOM),
            'type' => $vente->getType()->value,
            'mode' => $vente->getMode()->value,
            'moyenPaiement' => $vente->getMoyenPaiement()->value,
            'totalTtc' => $vente->getTotalTtc(),
            'motif' => $vente->getMotif(),
            'venteAnnulee' => $vente->getVenteAnnulee() ? (string) $vente->getVenteAnnulee()->getId() : null,
            'lignes' => $lignes,
        ];
    }
}
