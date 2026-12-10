<?php

namespace App\Controller;

use App\Repository\StockLegumeRepository;
use App\Repository\StructureRepository;
use App\Service\Panier\CompositionPanierService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PanierController extends AbstractController
{
    #[Route('/paniers', name: 'app_paniers', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        CompositionPanierService $compositionService,
        StockLegumeRepository $stockLegumeRepository,
        StructureRepository $structureRepository
    ): Response {
        // 1. Récupération de la structure de démonstration.
        $structure = $structureRepository->findOneBy([
            'nom' => 'Jardins de Cocagne de Thaon-les-Vosges',
        ]);

        // 2. Initialisation des données des produits.
        $prix = [];
        $unites = [];
        $pasDistribution = [];
        $quantites = [];

        // 3. Récupération des stocks depuis PostgreSQL.
        if ($structure !== null) {
            $stocksBDD = $stockLegumeRepository->findBy([
                'structure' => $structure,
                'periode' => 'automne-hiver 2026-2027',
            ]);

            foreach ($stocksBDD as $stockBDD) {
                $produit = $stockBDD->getProduit();

                if ($produit === null) {
                    continue;
                }

                // Exclure les produits représentant des paniers.
                if (!in_array(
                    $produit->getType(),
                    ['legume', 'fruit'],
                    true
                )) {
                    continue;
                }

                $nom = $produit->getNom();

                if ($nom === null) {
                    continue;
                }

                // Construire une clé compatible avec notre algorithme.
                // Exemple : "Pommes de terre" -> "pommes_de_terre".
                $cle = strtolower(str_replace(' ', '_', $nom));

                $prix[$cle] = $produit->getPrixHt();
                $unites[$cle] = $produit->getUnite();
                $quantites[$cle] = (string) $stockBDD->getQuantite();

                // Règle provisoire :
                // kg = distribution par 0,1 kg
                // pièce ou botte = distribution par unité entière.
                $pasDistribution[$cle] = in_array(
                    $produit->getUnite(),
                    ['pièce', 'botte'],
                    true
                ) ? 1.0 : 0.1;
            }
        }

        // 4. Paramètres provisoires des types de paniers.
        $nombresPaniers = [
            'Simple' => '10',
            'Familial' => '5',
        ];

        $valeursCibles = [
            'Simple' => 5.0,
            'Familial' => 10.0,
        ];

        // 5. Méthodes de répartition disponibles.
        $methodeRepartition = 'equitable';

        $methodesAutorisees = [
            'equitable',
            'homogene',
        ];

        // 6. Initialisation des résultats et des erreurs.
        $erreurs = [];
        $resultat = null;
        $analyseDiversite = [];

        // Empêcher le calcul lorsqu'aucun stock n'est disponible.
        if (empty($quantites)) {
            $erreurs[] = 'Aucun stock disponible pour cette structure et cette période.';
        }

        // 7. Traitement du formulaire.
        if ($request->isMethod('POST')) {

            // Vérification du jeton CSRF.
            $token = $request->request->get('_csrf_token', '');

            if (
                !is_string($token)
                || !$this->isCsrfTokenValid(
                    'composition_paniers',
                    $token
                )
            ) {
                $erreurs[] =
                    'Jeton de sécurité invalide. Veuillez réessayer.';
            }

            // Récupération des données envoyées par le formulaire.
            $quantitesEnvoyees = $request->request->all('stocks');
            $paniersEnvoyes = $request->request->all('paniers');

            // Récupération de la méthode de répartition.
            $methodeEnvoyee = $request->request->get(
                'methode_repartition',
                ''
            );

            if (
                !is_string($methodeEnvoyee)
                || !in_array(
                    $methodeEnvoyee,
                    $methodesAutorisees,
                    true
                )
            ) {
                $erreurs[] = 'Méthode de répartition invalide.';
            } else {
                $methodeRepartition = $methodeEnvoyee;
            }

            // Mise à jour des quantités saisies dans le formulaire.
            foreach ($quantites as $legume => $valeurParDefaut) {
                $saisie = $quantitesEnvoyees[$legume] ?? '';

                $quantites[$legume] = is_scalar($saisie)
                    ? (string) $saisie
                    : '';
            }

            // Mise à jour du nombre de paniers.
            foreach ($nombresPaniers as $nom => $valeurParDefaut) {
                $saisie = $paniersEnvoyes[$nom] ?? '';

                $nombresPaniers[$nom] = is_scalar($saisie)
                    ? (string) $saisie
                    : '';
            }
        }

        // 8. Validation et construction du tableau des stocks.
        $stocks = [];

        foreach ($quantites as $legume => $saisie) {
            $quantite = filter_var(
                $saisie,
                FILTER_VALIDATE_FLOAT
            );

            if (
                $quantite === false
                || !is_finite($quantite)
                || $quantite < 0
                || $quantite > 1000000
            ) {
                $erreurs[] =
                    'Quantité invalide pour : '
                    . str_replace('_', ' ', $legume);

                continue;
            }

            $stocks[$legume] = [
                'quantite' => $quantite,
                'prix' => $prix[$legume],
                'unite' => $unites[$legume],
                'pasDistribution' => $pasDistribution[$legume] ?? null,
            ];
        }

        // 9. Validation et construction des types de paniers.
        $typesPaniers = [];

        foreach ($nombresPaniers as $nom => $saisie) {
            $nombre = filter_var(
                $saisie,
                FILTER_VALIDATE_INT
            );

            if (
                $nombre === false
                || $nombre < 0
                || $nombre > 100000
            ) {
                $erreurs[] =
                    'Nombre de paniers invalide : ' . $nom;

                continue;
            }

            $typesPaniers[] = [
                'nom' => $nom,
                'nombre' => $nombre,
                'valeurCible' => $valeursCibles[$nom],
            ];
        }

        // 10. Calcul de la composition.
        if (empty($erreurs)) {

            if ($methodeRepartition === 'homogene') {

                // Répartition homogène des produits entre les paniers.
                $resultat = $compositionService
                    ->genererCompositionHomogene(
                        $stocks,
                        $typesPaniers
                    );

            } else {

                // Répartition équitable selon les valeurs cibles.
                $resultat = $compositionService
                    ->genererCompositionEquitable(
                        $stocks,
                        $typesPaniers
                    );
            }

            // Analyse de la diversité des paniers générés.
            $analyseDiversite = $compositionService
                ->analyserDiversite($resultat);
        }

        // 11. Affichage du formulaire et des résultats.
        return $this->render('paniers/index.html.twig', [
            'prix' => $prix,
            'quantites' => $quantites,
            'nombresPaniers' => $nombresPaniers,
            'valeursCibles' => $valeursCibles,
            'methodeRepartition' => $methodeRepartition,
            'erreurs' => $erreurs,
            'resultat' => $resultat,
            'analyseDiversite' => $analyseDiversite,
            'unites' => $unites,
        ]);
    }
}
