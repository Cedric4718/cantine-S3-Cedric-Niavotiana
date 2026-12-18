# NOTES du binôme

## Le binôme

| | Nom et prénom | Numéro d'étudiant | Identifiant GitHub ou GitLab |
|---|---|---|---|
| Étudiant A | RAVELOJAONA Liantsoa Cedric | ETU004718 | Cedric4718 |
| Étudiant B | RAZAKAMALANTO Niavotiana Hambinintsoa | ETU004878 | niavotiana50 |

Adresse du dépôt public : https://github.com/Cedric4718/cantine-S3-Cedric-Niavotiana

---

## Aide-mémoire

### Flight : lire un formulaire et réafficher la page

```php
Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();   // tableau : nom du champ => valeur
    $client = $donnees['client'] ?? '';              // '' si le champ est absent

    // ... contrôles, enregistrement ...

    Flight::render('accueil', [
        // mêmes clés que dans la route GET / : reservations, menus, message, type, saisie, dateJour
    ]);
});

Flight::route('POST /annuler/@id', function (string $id) {
    // $id vient de l'adresse : /annuler/6 donne '6'
});
```

### PDO : requête préparée

```php
$pdo = Database::connexion();

$stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
$stmt->execute([':code' => $menu]);
$prix = $stmt->fetchColumn();        // false si aucune ligne

$stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
$stmt->execute([':id' => $id]);
$ligne = $stmt->fetch();             // tableau, ou false si aucune ligne
```

- `INSERT` et `UPDATE` : même principe, avec `execute([...])`. `$pdo->lastInsertId()` donne le numéro créé.
- `SUM(colonne)` additionne, `COALESCE(SUM(colonne), 0)` donne 0 quand il n'y a aucune ligne.
- Les dates `AAAA-MM-JJ` se comparent comme du texte : `'2026-03-10' <= '2026-03-12'` est vrai, en PHP comme en SQL.

### Dates en PHP

```php
// Écart en jours entre deux dates (négatif si la seconde est avant la première)
$a = new DateTime('2026-03-02');
$b = new DateTime('2026-03-10');
$ecart = (int) $a->diff($b)->format('%r%a');      // 8

// Vérifier qu'une date existe vraiment
$d = DateTime::createFromFormat('!Y-m-d', $texte);
$valide = $d !== false && $d->format('Y-m-d') === $texte;   // 2026-02-30 : faux

// Passer au jour suivant
$jour = new DateTime('2026-03-10');
$jour->modify('+1 day');                           // 2026-03-11
```

### Argent : entiers seulement

```php
$dixPourCent = intdiv($montant * 10, 100);   // division entière : pas de virgule
```

Pour l'arrondi à la centaine supérieure, les résultats à obtenir sont : 4 950 → 5 000, 5 000 → 5 000, 5 001 → 5 100.
Cherchez une méthode avec `intdiv` ou avec `%` (le reste de la division), puis vérifiez-la sur ces trois valeurs.

---

## Nos décisions

Les règles R1 à R4 sont appliquées dans la route `POST /reserver`, dans l'ordre demandé. Les tests automatisés N1-01 à N1-24 ont tous réussi ; les cas refusés n'ont ajouté aucune réservation. La date du jour est lue dans le formulaire et les requêtes SQL utilisant les valeurs du formulaire sont préparées. Ce contrôle technique a été réalisé avec une aide IA ; il ne remplace pas la relecture croisée à faire et consigner par les deux étudiants. Les noms complets et numéros d'étudiant restent à compléter par le binôme. Les réponses du niveau 2 sont des propositions à vérifier avec les règles et les tests de ce niveau.

---

## Réponses aux questions de réflexion

### Niveau 1

> Propositions préparées avec une aide IA : les deux étudiants doivent les vérifier, les comprendre et les reformuler avec leurs propres mots avant la remise.

1. Les contrôles du navigateur améliorent le confort, mais ils peuvent être contournés ou ne pas être utilisés par un autre client HTTP. Le serveur doit donc vérifier les données avant de les enregistrer.
2. La requête de disponibilité ne somme que les réservations dont le statut est `confirmee`. Si les réservations annulées étaient comptées, des places libérées sembleraient encore occupées et Mme Hanta pourrait refuser des demandes à tort.
3. Un ordre fixe rend le résultat prévisible et n'affiche qu'un seul refus à la fois. Par exemple, un nom vide avec une date invalide viole R1 et R2 ; R1 est affichée, car elle est vérifiée en premier.

### Niveau 2

> Propositions préparées avec une aide IA : vérifiez-les et reformulez-les avec vos propres mots après avoir terminé et compris les règles du niveau 2.

1. Les nombres à virgule sont représentés en binaire avec une précision limitée ; ainsi, en PHP, `0.1 + 0.2 == 0.3` vaut `false`. Utiliser des entiers en Ariary évite que ces approximations ne faussent les montants.
2. Garder la ligne avec le statut `annulee` conserve l'historique, dont le montant initial et la date de réservation. On peut aussi garder la date d'annulation et le montant remboursé, informations perdues si la ligne est supprimée.
3. Passer la date du jour en paramètre rend les tests reproductibles d'une exécution à l'autre. Cela permet de tester des dates fixes, y compris des scénarios passés ou futurs, sans dépendre de l'horloge du serveur.
