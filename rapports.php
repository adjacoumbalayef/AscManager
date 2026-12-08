<?php
require_once __DIR__ . '/config/connexion.php';

$dateDebut = $_GET['date_debut'] ?? date('Y-01-01');
$dateFin = $_GET['date_fin'] ?? date('Y-m-d');

function hRapport($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function dateRapportValide($date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

if (!dateRapportValide($dateDebut)) {
    $dateDebut = date('Y-01-01');
}

if (!dateRapportValide($dateFin)) {
    $dateFin = date('Y-m-d');
}

if ($dateDebut > $dateFin) {
    $temp = $dateDebut;
    $dateDebut = $dateFin;
    $dateFin = $temp;
}

// FINANCES
$stmt = $connexion->prepare(
    "SELECT COALESCE(SUM(montant), 0)
     FROM recettes
     WHERE date_recette BETWEEN ? AND ?"
);
$stmt->execute([$dateDebut, $dateFin]);
$totalRecettes = (float) $stmt->fetchColumn();

$stmt = $connexion->prepare(
    "SELECT COALESCE(SUM(montant), 0)
     FROM depenses
     WHERE date_depense BETWEEN ? AND ?"
);
$stmt->execute([$dateDebut, $dateFin]);
$totalDepenses = (float) $stmt->fetchColumn();

$soldePeriode = $totalRecettes - $totalDepenses;

// MEMBRES
$stmt = $connexion->query(
    "SELECT COUNT(*) FROM membres"
);
$totalMembres = (int) $stmt->fetchColumn();

$stmt = $connexion->query(
    "SELECT COUNT(*) FROM membres WHERE statut = 'Actif'"
);
$membresActifs = (int) $stmt->fetchColumn();

$stmt = $connexion->query(
    "SELECT COUNT(*) FROM membres WHERE statut = 'Inactif'"
);
$membresInactifs = (int) $stmt->fetchColumn();

// COTISATIONS SUR LA PÉRIODE
$stmt = $connexion->prepare(
    "SELECT
        COUNT(*) AS nombre,
        COALESCE(SUM(montant), 0) AS total
     FROM cotisations
     WHERE date_paiement BETWEEN ? AND ?"
);
$stmt->execute([$dateDebut, $dateFin]);
$statsCotisations = $stmt->fetch(PDO::FETCH_ASSOC);

// ÉQUIPES ET JOUEURS
$totalEquipes = (int) $connexion->query(
    "SELECT COUNT(*) FROM equipes"
)->fetchColumn();

$totalJoueurs = (int) $connexion->query(
    "SELECT COUNT(*) FROM joueurs"
)->fetchColumn();

// MATCHS SUR LA PÉRIODE
$stmt = $connexion->prepare(
    "SELECT
        COUNT(*) AS nombre,
        COALESCE(SUM(CASE WHEN statut = 'Termine' THEN 1 ELSE 0 END), 0) AS termines,
        COALESCE(SUM(CASE WHEN statut = 'Programme' THEN 1 ELSE 0 END), 0) AS programmes
     FROM matchs
     WHERE date_match >= ? AND date_match < DATE_ADD(?, INTERVAL 1 DAY)"
);
$stmt->execute([$dateDebut, $dateFin]);
$statsMatchs = $stmt->fetch(PDO::FETCH_ASSOC);

// ACTIVITÉS SUR LA PÉRIODE
$stmt = $connexion->prepare(
    "SELECT
        COUNT(*) AS nombre,
        COALESCE(SUM(CASE WHEN statut = 'Terminee' THEN 1 ELSE 0 END), 0) AS terminees,
        COALESCE(SUM(CASE WHEN statut = 'Prevue' THEN 1 ELSE 0 END), 0) AS prevues
     FROM activites
     WHERE DATE(date_debut) BETWEEN ? AND ?"
);
$stmt->execute([$dateDebut, $dateFin]);
$statsActivites = $stmt->fetch(PDO::FETCH_ASSOC);

// RECETTES PAR CATÉGORIE
$stmt = $connexion->prepare(
    "SELECT categorie, SUM(montant) AS total
     FROM recettes
     WHERE date_recette BETWEEN ? AND ?
     GROUP BY categorie
     ORDER BY total DESC"
);
$stmt->execute([$dateDebut, $dateFin]);
$recettesParCategorie = $stmt->fetchAll(PDO::FETCH_ASSOC);

// DÉPENSES PAR CATÉGORIE
$stmt = $connexion->prepare(
    "SELECT categorie, SUM(montant) AS total
     FROM depenses
     WHERE date_depense BETWEEN ? AND ?
     GROUP BY categorie
     ORDER BY total DESC"
);
$stmt->execute([$dateDebut, $dateFin]);
$depensesParCategorie = $stmt->fetchAll(PDO::FETCH_ASSOC);

// DERNIÈRES OPÉRATIONS FINANCIÈRES
$stmt = $connexion->prepare(
    "SELECT date_operation, libelle, montant, type_operation
     FROM (
         SELECT date_recette AS date_operation,
                libelle, montant, 'Recette' AS type_operation
         FROM recettes
         WHERE date_recette BETWEEN ? AND ?

         UNION ALL

         SELECT date_depense AS date_operation,
                libelle, montant, 'Dépense' AS type_operation
         FROM depenses
         WHERE date_depense BETWEEN ? AND ?
     ) AS operations
     ORDER BY date_operation DESC
     LIMIT 20"
);
$stmt->execute([$dateDebut, $dateFin, $dateDebut, $dateFin]);
$dernieresOperations = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports - ASC Manager</title>
    <link rel="stylesheet" href="style.css?v=3">

    <style>
        .rapport-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .rapport-periode {
            display: flex;
            gap: 15px;
            align-items: end;
            flex-wrap: wrap;
        }

        .rapport-periode .groupe-formulaire {
            flex: 1;
            min-width: 170px;
        }

        .rapport-section {
            margin-top: 25px;
        }

        .rapport-valeur-positive {
            font-weight: bold;
        }

        @media print {
            .menu-lateral,
            .barre-haute,
            .rapport-actions,
            .filtres,
            form {
                display: none !important;
            }

            .contenu-principal {
                margin: 0 !important;
                padding: 0 !important;
            }

            .carte,
            .statistique {
                break-inside: avoid;
                box-shadow: none !important;
            }

            body {
                background: white !important;
            }
        }
    </style>
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="bienvenue">
    <h1>Rapports et statistiques</h1>
    <p>Consultez les résultats financiers, sportifs et administratifs de l’ASC Cambérène.</p>
</section>

<section class="carte">
    <h2>Choisir une période</h2>

    <form action="rapports.php" method="GET" class="rapport-periode">
        <div class="groupe-formulaire">
            <label for="date_debut">Date de début</label>
            <input type="date" id="date_debut" name="date_debut"
                   value="<?php echo hRapport($dateDebut); ?>" required>
        </div>

        <div class="groupe-formulaire">
            <label for="date_fin">Date de fin</label>
            <input type="date" id="date_fin" name="date_fin"
                   value="<?php echo hRapport($dateFin); ?>" required>
        </div>

        <button type="submit" class="bouton">Actualiser</button>
    </form>

    <p>
        <strong>Période sélectionnée :</strong>
        du <?php echo date('d/m/Y', strtotime($dateDebut)); ?>
        au <?php echo date('d/m/Y', strtotime($dateFin)); ?>
    </p>
</section>

<div class="rapport-actions">
    <button type="button" class="bouton" onclick="window.print()">
        Imprimer les rapports
    </button>
    <a href="rapports.php" class="bouton bouton-secondaire">
        Réinitialiser la période
    </a>
</div>

<section class="rapport-section">
    <h2>Rapport financier</h2>

    <div class="grille-statistiques">
        <div class="statistique">
            <h3>Recettes de la période</h3>
            <p><?php echo number_format($totalRecettes, 0, ',', ' '); ?> FCFA</p>
        </div>

        <div class="statistique">
            <h3>Dépenses de la période</h3>
            <p><?php echo number_format($totalDepenses, 0, ',', ' '); ?> FCFA</p>
        </div>

        <div class="statistique">
            <h3>Solde de la période</h3>
            <p><?php echo number_format($soldePeriode, 0, ',', ' '); ?> FCFA</p>
        </div>
    </div>
</section>

<section class="carte rapport-section">
    <h2>Recettes par catégorie</h2>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Catégorie</th>
                    <th>Montant total</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recettesParCategorie): ?>
                    <?php foreach ($recettesParCategorie as $ligne): ?>
                        <tr>
                            <td><?php echo hRapport($ligne['categorie']); ?></td>
                            <td><?php echo number_format((float) $ligne['total'], 0, ',', ' '); ?> FCFA</td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="2">Aucune recette sur cette période.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="carte rapport-section">
    <h2>Dépenses par catégorie</h2>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Catégorie</th>
                    <th>Montant total</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($depensesParCategorie): ?>
                    <?php foreach ($depensesParCategorie as $ligne): ?>
                        <tr>
                            <td><?php echo hRapport($ligne['categorie']); ?></td>
                            <td><?php echo number_format((float) $ligne['total'], 0, ',', ' '); ?> FCFA</td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="2">Aucune dépense sur cette période.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="rapport-section">
    <h2>Rapport des membres</h2>

    <div class="grille-statistiques">
        <div class="statistique">
            <h3>Total des membres</h3>
            <p><?php echo $totalMembres; ?></p>
        </div>

        <div class="statistique">
            <h3>Membres actifs</h3>
            <p><?php echo $membresActifs; ?></p>
        </div>

        <div class="statistique">
            <h3>Membres inactifs</h3>
            <p><?php echo $membresInactifs; ?></p>
        </div>
    </div>
</section>

<section class="rapport-section">
    <h2>Rapport des cotisations</h2>

    <div class="grille-statistiques">
        <div class="statistique">
            <h3>Nombre de cotisations</h3>
            <p><?php echo (int) $statsCotisations['nombre']; ?></p>
        </div>

        <div class="statistique">
            <h3>Total encaissé</h3>
            <p><?php echo number_format((float) $statsCotisations['total'], 0, ',', ' '); ?> FCFA</p>
        </div>
    </div>
</section>

<section class="rapport-section">
    <h2>Rapport sportif</h2>

    <div class="grille-statistiques">
        <div class="statistique">
            <h3>Équipes</h3>
            <p><?php echo $totalEquipes; ?></p>
        </div>

        <div class="statistique">
            <h3>Joueurs inscrits</h3>
            <p><?php echo $totalJoueurs; ?></p>
        </div>

        <div class="statistique">
            <h3>Matchs sur la période</h3>
            <p><?php echo (int) $statsMatchs['nombre']; ?></p>
        </div>

        <div class="statistique">
            <h3>Matchs terminés</h3>
            <p><?php echo (int) $statsMatchs['termines']; ?></p>
        </div>

        <div class="statistique">
            <h3>Matchs programmés</h3>
            <p><?php echo (int) $statsMatchs['programmes']; ?></p>
        </div>
    </div>
</section>

<section class="rapport-section">
    <h2>Rapport des activités</h2>

    <div class="grille-statistiques">
        <div class="statistique">
            <h3>Nombre d'activités</h3>
            <p><?php echo (int) $statsActivites['nombre']; ?></p>
        </div>

        <div class="statistique">
            <h3>Activités terminées</h3>
            <p><?php echo (int) $statsActivites['terminees']; ?></p>
        </div>

        <div class="statistique">
            <h3>Activités prévues</h3>
            <p><?php echo (int) $statsActivites['prevues']; ?></p>
        </div>
    </div>
</section>

<section class="carte rapport-section">
    <h2>Dernières opérations financières de la période</h2>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Libellé</th>
                    <th>Type</th>
                    <th>Montant</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($dernieresOperations): ?>
                    <?php foreach ($dernieresOperations as $operation): ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($operation['date_operation'])); ?></td>
                            <td><?php echo hRapport($operation['libelle']); ?></td>
                            <td><?php echo hRapport($operation['type_operation']); ?></td>
                            <td><?php echo number_format((float) $operation['montant'], 0, ',', ' '); ?> FCFA</td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4">Aucune opération sur cette période.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>