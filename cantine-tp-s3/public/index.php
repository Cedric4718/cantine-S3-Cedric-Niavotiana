<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\CalculPrix;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $client = trim(is_string($donnees['client'] ?? null) ? $donnees['client'] : '');
    $menu = is_string($donnees['menu'] ?? null) ? $donnees['menu'] : '';
    $texteCouverts = is_string($donnees['couverts'] ?? null) ? $donnees['couverts'] : '';
    $dateDebut = is_string($donnees['date_debut'] ?? null) ? $donnees['date_debut'] : '';
    $dateFin = is_string($donnees['date_fin'] ?? null) ? $donnees['date_fin'] : '';
    $dateJour = is_string($donnees['date_jour'] ?? null) ? $donnees['date_jour'] : '';
    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $texteCouverts,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
    ];

    $menuExiste = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $menuExiste->execute([':code' => $menu]);
    $prixCouvert = $menuExiste->fetchColumn();
    $couvertsValides = preg_match('/\A[0-9]+\z/', $texteCouverts) === 1;

    if (
        mb_strlen($client, 'UTF-8') < 1
        || mb_strlen($client, 'UTF-8') > 40
        || !$couvertsValides
        || (int) $texteCouverts < 1
        || (int) $texteCouverts > 50
        || $prixCouvert === false
    ) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R1 : nom, couverts ou menu invalide.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $dateDebutObjet = DateTimeImmutable::createFromFormat('!Y-m-d', $dateDebut);
    $erreursDebut = DateTimeImmutable::getLastErrors();
    $dateFinObjet = DateTimeImmutable::createFromFormat('!Y-m-d', $dateFin);
    $erreursFin = DateTimeImmutable::getLastErrors();
    $debutValide = $dateDebutObjet !== false
        && ($erreursDebut === false || ($erreursDebut['warning_count'] === 0 && $erreursDebut['error_count'] === 0))
        && $dateDebutObjet->format('Y-m-d') === $dateDebut;
    $finValide = $dateFinObjet !== false
        && ($erreursFin === false || ($erreursFin['warning_count'] === 0 && $erreursFin['error_count'] === 0))
        && $dateFinObjet->format('Y-m-d') === $dateFin;

    if (!$debutValide || !$finValide || $dateFinObjet < $dateDebutObjet) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R2 : dates invalides ou fin avant le début.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $duree = (int) $dateDebutObjet->diff($dateFinObjet)->format('%a') + 1;
    if ($duree > 5) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R2 : la durée ne peut pas dépasser 5 jours.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $dateJourObjet = DateTimeImmutable::createFromFormat('!Y-m-d', $dateJour);
    $erreursJour = DateTimeImmutable::getLastErrors();
    $jourValide = $dateJourObjet !== false
        && ($erreursJour === false || ($erreursJour['warning_count'] === 0 && $erreursJour['error_count'] === 0))
        && $dateJourObjet->format('Y-m-d') === $dateJour;
    $delaiPreparation = $jourValide
        ? (int) $dateJourObjet->diff($dateDebutObjet)->format('%r%a')
        : null;

    if (!$jourValide || $delaiPreparation < 2) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R3 : le premier jour doit être au moins 2 jours après la date du jour.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $repas = (int) $texteCouverts * $duree;
    $montant = CalculPrix::calculer($repas, (int) $prixCouvert, $delaiPreparation);

    $verifierDisponibilite = $pdo->prepare(
        "SELECT COALESCE(SUM(couverts), 0)
         FROM reservations
         WHERE statut = 'confirmee'
           AND date_debut <= :jour
           AND date_fin >= :jour"
    );
    for ($jour = $dateDebutObjet; $jour <= $dateFinObjet; $jour = $jour->modify('+1 day')) {
        $verifierDisponibilite->execute([':jour' => $jour->format('Y-m-d')]);
        if ((int) $verifierDisponibilite->fetchColumn() + (int) $texteCouverts > 120) {
            Flight::render('accueil', [
                'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
                'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
                'message' => 'R4 : il ne reste pas assez de places pour toute la période.',
                'type' => 'erreur',
                'saisie' => $saisie,
                'dateJour' => $dateJour,
            ]);
            return;
        }
    }

    $inserer = $pdo->prepare(
        "INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES
            (:client, :menu, :couverts, :date_debut, :date_fin, :montant, 'confirmee', :date_reservation)"
    );
    $inserer->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => (int) $texteCouverts,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin,
        ':montant' => $montant,
        ':date_reservation' => $dateJour,
    ]);

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => 'Réservation enregistrée. Montant : ' . number_format($montant, 0, '', ' ') . ' Ar.',
        'type' => 'succes',
        'saisie' => [],
        'dateJour' => $dateJour,
    ]);
});

Flight::start();
