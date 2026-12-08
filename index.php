<?php
require_once __DIR__ . '/config/connexion.php';

$aujourdHui = date('Y-m-d');
$debutMois = date('Y-m-01');

$nbMembres = (int) $connexion->query(
    "SELECT COUNT(*) FROM membres WHERE statut = 'Actif'"
)->fetchColumn();

$nbJoueurs = (int) $connexion->query(
    "SELECT COUNT(*) FROM joueurs"
)->fetchColumn();

$nbActivites = (int) $connexion->query(
    "SELECT COUNT(*) FROM activites
     WHERE statut IN ('Prevue', 'En cours')
       AND date_debut >= CURDATE()"
)->fetchColumn();

$requeteCotisations = $connexion->prepare(
    "SELECT COALESCE(SUM(montant), 0)
     FROM cotisations
     WHERE date_paiement BETWEEN ? AND ?"
);
$requeteCotisations->execute([$debutMois, $aujourdHui]);
$totalCotisations = (float) $requeteCotisations->fetchColumn();

$requeteRecettes = $connexion->prepare(
    "SELECT COALESCE(SUM(montant), 0)
     FROM recettes
     WHERE date_recette BETWEEN ? AND ?"
);
$requeteRecettes->execute([$debutMois, $aujourdHui]);
$totalRecettes = (float) $requeteRecettes->fetchColumn();

$requeteDepenses = $connexion->prepare(
    "SELECT COALESCE(SUM(montant), 0)
     FROM depenses
     WHERE date_depense BETWEEN ? AND ?"
);
$requeteDepenses->execute([$debutMois, $aujourdHui]);
$totalDepenses = (float) $requeteDepenses->fetchColumn();

$soldeMois = $totalCotisations + $totalRecettes - $totalDepenses;

$prochainesActivites = $connexion->query(
    "SELECT titre, type_activite, date_debut, lieu
     FROM activites
     WHERE statut IN ('Prevue', 'En cours')
       AND date_debut >= CURDATE()
     ORDER BY date_debut ASC
     LIMIT 5"
)->fetchAll();

function montantFCFA($montant) {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - ASC Manager Cambérène</title>

    <link rel="stylesheet" href="style.css?v=2">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<div class="bienvenue">
    <h1>Tableau de bord</h1>
    <p>Voici la situation de votre ASC pour le mois en cours.</p>
</div>

<div class="grille-statistiques">
    <div class="statistique">
        <p>👥 Membres actifs</p>
        <h2><?= $nbMembres ?></h2>
    </div>

    <div class="statistique">
        <p>⚽ Joueurs inscrits</p>
        <h2><?= $nbJoueurs ?></h2>
    </div>

    <div class="statistique">
        <p>💰 Cotisations du mois</p>
        <h2><?= montantFCFA($totalCotisations) ?></h2>
    </div>

    <div class="statistique">
        <p>🎭 Activités à venir</p>
        <h2><?= $nbActivites ?></h2>
    </div>

    <div class="statistique">
        <p>📥 Autres recettes du mois</p>
        <h2><?= montantFCFA($totalRecettes) ?></h2>
    </div>

    <div class="statistique">
        <p>📤 Dépenses du mois</p>
        <h2><?= montantFCFA($totalDepenses) ?></h2>
    </div>

    <div class="statistique">
        <p>💳 Solde net du mois</p>
        <h2><?= montantFCFA($soldeMois) ?></h2>
    </div>
</div>

<div class="carte" style="margin-top: 25px;">
    <h2>Prochaines activités</h2>

    <?php if (empty($prochainesActivites)): ?>
        <p>Aucune activité programmée pour le moment.</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Activité</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Lieu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prochainesActivites as $activite): ?>
                        <tr>
                            <td><?= htmlspecialchars($activite['titre']) ?></td>
                            <td><?= htmlspecialchars($activite['type_activite']) ?></td>
                            <td>
                                <?= date('d/m/Y H:i', strtotime($activite['date_debut'])) ?>
                            </td>
                            <td><?= htmlspecialchars($activite['lieu'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>