<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';

$localitesAutorisees = [
    'Pikine', 'Guediawaye', 'Rufisque',
    'Dakar', 'Thiaroye', 'Autre'
];

$statutsLibelles = [
    'Programme' => 'Programmé',
    'En cours' => 'En cours',
    'Termine' => 'Terminé',
    'Reporte' => 'Reporté',
    'Annule' => 'Annulé'
];

$statutsAutorises = array_keys($statutsLibelles);

function h($valeur)
{
    return htmlspecialchars(
        (string) ($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function redirigerMatch($parametre)
{
    header('Location: matchs.php?' . $parametre);
    exit;
}

/* =========================================
   1. AJOUTER UN MATCH
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'ajouter_match'
) {
    $idEquipe = filter_var(
        $_POST['id_equipe'] ?? '',
        FILTER_VALIDATE_INT
    );

    $adversaire = trim($_POST['adversaire'] ?? '');
    $dateMatch = $_POST['date_match'] ?? '';
    $typeLieu = $_POST['type_lieu'] ?? '';
    $localite = trim($_POST['localite'] ?? '');
    $terrain = trim($_POST['terrain'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $date = DateTime::createFromFormat(
        '!Y-m-d\TH:i',
        $dateMatch
    );

    $dateValide = $date
        && $date->format('Y-m-d\TH:i') === $dateMatch;

    $lieu = '';

    if ($typeLieu === 'Domicile') {
        $lieu = 'À domicile - ' .
            ($terrain !== ''
                ? $terrain
                : "Terrain de l'ASC Cambérène");
    } elseif ($typeLieu === 'Exterieur') {
        if (!in_array($localite, $localitesAutorisees, true)) {
            $message = 'Choisis une localité valide.';
            $typeMessage = 'erreur';
        } elseif ($localite === 'Autre' && $terrain === '') {
            $message = 'Précise la localité et le terrain du match.';
            $typeMessage = 'erreur';
        } else {
            $nomLocalite = $localite === 'Guediawaye'
                ? 'Guédiawaye'
                : $localite;

            $lieu = 'À l’extérieur - ' . $nomLocalite;

            if ($terrain !== '') {
                $lieu .= ' - ' . $terrain;
            }
        }
    } else {
        $message = 'Choisis le lieu du match.';
        $typeMessage = 'erreur';
    }

    if ($message === '') {
        if (!$idEquipe || $idEquipe < 1) {
            $message = 'Choisis une équipe.';
            $typeMessage = 'erreur';
        } elseif ($adversaire === '' || strlen($adversaire) > 150) {
            $message = "Le nom de l'adversaire est obligatoire et limité à 150 caractères.";
            $typeMessage = 'erreur';
        } elseif (!$dateValide) {
            $message = 'Saisis une date et une heure valides.';
            $typeMessage = 'erreur';
        } else {
            try {
                $requeteEquipe = $connexion->prepare(
                    "SELECT id_equipe
                     FROM equipes
                     WHERE id_equipe = ?
                       AND statut = 'Active'"
                );
                $requeteEquipe->execute([$idEquipe]);

                if (!$requeteEquipe->fetch()) {
                    throw new RuntimeException(
                        "L'équipe sélectionnée n'existe pas ou est inactive."
                    );
                }

                $requete = $connexion->prepare(
                    "INSERT INTO matchs (
                        id_equipe,
                        adversaire,
                        date_match,
                        lieu,
                        statut,
                        notes
                    ) VALUES (?, ?, ?, ?, 'Programme', ?)"
                );

                $requete->execute([
                    $idEquipe,
                    $adversaire,
                    str_replace('T', ' ', $dateMatch) . ':00',
                    $lieu,
                    $notes !== '' ? $notes : null
                ]);

                redirigerMatch('succes=ajout');

            } catch (RuntimeException $e) {
                $message = $e->getMessage();
                $typeMessage = 'erreur';
            } catch (PDOException $e) {
                error_log('Erreur ajout match : ' . $e->getMessage());
                $message = "Impossible d'enregistrer le match.";
                $typeMessage = 'erreur';
            }
        }
    }
}

/* =========================================
   2. MODIFIER UN MATCH COMPLET
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'modifier_match_complet'
) {
    $idMatch = filter_var(
        $_POST['id_match'] ?? '',
        FILTER_VALIDATE_INT
    );

    $idEquipe = filter_var(
        $_POST['id_equipe'] ?? '',
        FILTER_VALIDATE_INT
    );

    $adversaire = trim($_POST['adversaire'] ?? '');
    $dateMatch = $_POST['date_match'] ?? '';
    $typeLieu = $_POST['type_lieu'] ?? '';
    $localite = trim($_POST['localite'] ?? '');
    $terrain = trim($_POST['terrain'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $statut = $_POST['statut'] ?? '';
    $butsAsc = $_POST['buts_asc'] ?? '';
    $butsAdversaire = $_POST['buts_adversaire'] ?? '';

    $date = DateTime::createFromFormat(
        '!Y-m-d\TH:i',
        $dateMatch
    );

    $dateValide = $date
        && $date->format('Y-m-d\TH:i') === $dateMatch;

    $lieu = '';

    if ($typeLieu === 'Domicile') {
        $lieu = 'À domicile - ' .
            ($terrain !== ''
                ? $terrain
                : "Terrain de l'ASC Cambérène");
    } elseif ($typeLieu === 'Exterieur') {
        if (!in_array($localite, $localitesAutorisees, true)) {
            $message = 'Choisis une localité valide.';
        } elseif ($localite === 'Autre' && $terrain === '') {
            $message = 'Précise la localité et le terrain du match.';
        } else {
            $nomLocalite = $localite === 'Guediawaye'
                ? 'Guédiawaye'
                : $localite;

            $lieu = 'À l’extérieur - ' . $nomLocalite;

            if ($terrain !== '') {
                $lieu .= ' - ' . $terrain;
            }
        }
    } else {
        $message = 'Choisis un type de lieu valide.';
    }

    $scoreNecessaire = in_array(
        $statut,
        ['En cours', 'Termine'],
        true
    );

    $scoreValide = !$scoreNecessaire || (
        $butsAsc !== ''
        && $butsAdversaire !== ''
        && ctype_digit((string) $butsAsc)
        && ctype_digit((string) $butsAdversaire)
        && (int) $butsAsc <= 99
        && (int) $butsAdversaire <= 99
    );

    if (!$idMatch || $idMatch < 1 || !$idEquipe || $idEquipe < 1) {
        $message = 'Le match ou l’équipe sélectionnée est invalide.';
    } elseif ($adversaire === '' || strlen($adversaire) > 150) {
        $message = "Le nom de l'adversaire est obligatoire et limité à 150 caractères.";
    } elseif (!$dateValide) {
        $message = 'Saisis une date et une heure valides.';
    } elseif (!in_array($statut, $statutsAutorises, true)) {
        $message = 'Choisis un statut valide.';
    } elseif (!$scoreValide) {
        $message = 'Pour un match en cours ou terminé, saisis les deux scores entre 0 et 99.';
    }

    if ($message !== '') {
        $typeMessage = 'erreur';
    } else {
        try {
            $requeteEquipe = $connexion->prepare(
                "SELECT id_equipe
                 FROM equipes
                 WHERE id_equipe = ?
                   AND (
                       statut = 'Active'
                       OR id_equipe = (
                           SELECT id_equipe
                           FROM matchs
                           WHERE id_match = ?
                       )
                   )"
            );
            $requeteEquipe->execute([$idEquipe, $idMatch]);

            if (!$requeteEquipe->fetch()) {
                throw new RuntimeException(
                    "L'équipe choisie n'existe pas ou est inactive."
                );
            }

            $requete = $connexion->prepare(
                "UPDATE matchs
                 SET id_equipe = ?,
                     adversaire = ?,
                     date_match = ?,
                     lieu = ?,
                     notes = ?,
                     statut = ?,
                     buts_asc = ?,
                     buts_adversaire = ?
                 WHERE id_match = ?"
            );

            $requete->execute([
                $idEquipe,
                $adversaire,
                str_replace('T', ' ', $dateMatch) . ':00',
                $lieu,
                $notes !== '' ? $notes : null,
                $statut,
                $scoreNecessaire ? (int) $butsAsc : null,
                $scoreNecessaire ? (int) $butsAdversaire : null,
                $idMatch
            ]);

            redirigerMatch('succes=modification');

        } catch (RuntimeException $e) {
            $message = $e->getMessage();
            $typeMessage = 'erreur';
        } catch (PDOException $e) {
            error_log('Erreur modification match : ' . $e->getMessage());
            $message = 'Impossible de modifier ce match.';
            $typeMessage = 'erreur';
        }
    }
}

/* =========================================
   3. MODIFIER LE SCORE ET LE STATUT
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'modifier_match'
) {
    $idMatch = filter_var(
        $_POST['id_match'] ?? '',
        FILTER_VALIDATE_INT
    );

    $statut = $_POST['statut'] ?? '';
    $butsAsc = $_POST['buts_asc'] ?? '';
    $butsAdversaire = $_POST['buts_adversaire'] ?? '';

    $scoreNecessaire = in_array(
        $statut,
        ['En cours', 'Termine'],
        true
    );

    $scoreValide = !$scoreNecessaire || (
        $butsAsc !== ''
        && $butsAdversaire !== ''
        && ctype_digit((string) $butsAsc)
        && ctype_digit((string) $butsAdversaire)
        && (int) $butsAsc <= 99
        && (int) $butsAdversaire <= 99
    );

    if (
        !$idMatch || $idMatch < 1
        || !in_array($statut, $statutsAutorises, true)
    ) {
        redirigerMatch('erreur=modification');
    }

    if (!$scoreValide) {
        redirigerMatch('erreur=score');
    }

    try {
        $requete = $connexion->prepare(
            "UPDATE matchs
             SET statut = ?,
                 buts_asc = ?,
                 buts_adversaire = ?
             WHERE id_match = ?"
        );

        $requete->execute([
            $statut,
            $scoreNecessaire ? (int) $butsAsc : null,
            $scoreNecessaire ? (int) $butsAdversaire : null,
            $idMatch
        ]);

        redirigerMatch('succes=modification');

    } catch (PDOException $e) {
        error_log('Erreur modification score : ' . $e->getMessage());
        redirigerMatch('erreur=modification');
    }
}

/* =========================================
   4. SUPPRIMER UN MATCH
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'supprimer_match'
) {
    $idMatch = filter_var(
        $_POST['id_match'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (!$idMatch || $idMatch < 1) {
        redirigerMatch('erreur=suppression');
    }

    try {
        $requete = $connexion->prepare(
            "DELETE FROM matchs WHERE id_match = ?"
        );
        $requete->execute([$idMatch]);

        if ($requete->rowCount() > 0) {
            redirigerMatch('succes=suppression');
        }

        redirigerMatch('erreur=suppression');

    } catch (PDOException $e) {
        error_log('Erreur suppression match : ' . $e->getMessage());
        redirigerMatch('erreur=suppression');
    }
}

/* =========================================
   5. MESSAGES
========================================= */
if (isset($_GET['succes'])) {
    if ($_GET['succes'] === 'ajout') {
        $message = 'Le match a été programmé avec succès.';
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'modification') {
        $message = 'Le match a été modifié avec succès.';
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'suppression') {
        $message = 'Le match a été supprimé.';
        $typeMessage = 'succes';
    }
}

if (isset($_GET['erreur'])) {
    if ($_GET['erreur'] === 'score') {
        $message = 'Pour un match en cours ou terminé, saisis les deux scores entre 0 et 99.';
        $typeMessage = 'erreur';
    } elseif ($_GET['erreur'] === 'modification') {
        $message = 'Impossible de modifier ce match.';
        $typeMessage = 'erreur';
    } elseif ($_GET['erreur'] === 'suppression') {
        $message = 'Impossible de supprimer ce match.';
        $typeMessage = 'erreur';
    }
}

/* =========================================
   6. EQUIPES ACTIVES
========================================= */
$requeteEquipes = $connexion->query(
    "SELECT id_equipe, nom_equipe, categorie
     FROM equipes
     WHERE statut = 'Active'
     ORDER BY nom_equipe"
);
$equipes = $requeteEquipes->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   7. CHARGER LE MATCH À MODIFIER
========================================= */
$matchEdition = null;

if (isset($_GET['modifier'])) {
    $idEdition = filter_var(
        $_GET['modifier'],
        FILTER_VALIDATE_INT
    );

    if ($idEdition && $idEdition > 0) {
        $requeteEdition = $connexion->prepare(
            "SELECT m.*, e.nom_equipe
             FROM matchs m
             INNER JOIN equipes e ON m.id_equipe = e.id_equipe
             WHERE m.id_match = ?"
        );
        $requeteEdition->execute([$idEdition]);
        $matchEdition = $requeteEdition->fetch(PDO::FETCH_ASSOC);

        if (!$matchEdition) {
            $message = 'Le match demandé est introuvable.';
            $typeMessage = 'erreur';
        } else {
            $trouve = false;

            foreach ($equipes as $equipe) {
                if (
                    (int) $equipe['id_equipe']
                    === (int) $matchEdition['id_equipe']
                ) {
                    $trouve = true;
                    break;
                }
            }

            if (!$trouve) {
                $equipes[] = [
                    'id_equipe' => $matchEdition['id_equipe'],
                    'nom_equipe' => $matchEdition['nom_equipe'],
                    'categorie' => 'Équipe actuelle'
                ];
            }
        }
    }
}

/* =========================================
   8. LISTE DES MATCHS
========================================= */
$requeteMatchs = $connexion->query(
    "SELECT
        m.id_match,
        m.id_equipe,
        m.adversaire,
        m.date_match,
        m.lieu,
        m.buts_asc,
        m.buts_adversaire,
        m.statut,
        m.notes,
        e.nom_equipe,
        e.categorie
     FROM matchs m
     INNER JOIN equipes e ON m.id_equipe = e.id_equipe
     ORDER BY m.date_match DESC"
);
$matchs = $requeteMatchs->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   9. STATISTIQUES
========================================= */
$totalMatchs = count($matchs);
$totalProgrammes = 0;
$totalTermines = 0;
$totalEnCours = 0;

foreach ($matchs as $match) {
    if ($match['statut'] === 'Programme') {
        $totalProgrammes++;
    } elseif ($match['statut'] === 'Termine') {
        $totalTermines++;
    } elseif ($match['statut'] === 'En cours') {
        $totalEnCours++;
    }
}

/* =========================================
   10. PREPARER LES CHAMPS DU FORMULAIRE D'EDITION
========================================= */
$lieuActuel = $matchEdition['lieu'] ?? '';
$typeLieuActuel = 'Domicile';
$localiteActuelle = '';
$terrainActuel = '';

if (strpos($lieuActuel, 'À l’extérieur - ') === 0) {
    $typeLieuActuel = 'Exterieur';
    $resteLieu = substr($lieuActuel, strlen('À l’extérieur - '));
    $partiesLieu = explode(' - ', $resteLieu, 2);
    $localiteActuelle = $partiesLieu[0] ?? '';
    $terrainActuel = $partiesLieu[1] ?? '';
} elseif (strpos($lieuActuel, 'À domicile - ') === 0) {
    $terrainActuel = substr($lieuActuel, strlen('À domicile - '));
}

if ($localiteActuelle === 'Guédiawaye') {
    $localiteActuelle = 'Guediawaye';
}

$datePourFormulaire = $matchEdition
    ? date('Y-m-d\TH:i', strtotime($matchEdition['date_match']))
    : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des matchs - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="contenu-page">

    <div class="bandeau-page">
        <h1>⚽ Gestion des matchs</h1>
        <p>Programme les rencontres, précise les lieux et suis les résultats de l'ASC Cambérène.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message <?= $typeMessage === 'succes'
            ? 'message-succes'
            : 'message-erreur' ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIQUES -->
    <div class="grille-statistiques">
        <div class="statistique">
            <div class="statistique-icone">📅</div>
            <div>
                <p class="statistique-titre">Total des matchs</p>
                <h2><?= $totalMatchs ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">⏳</div>
            <div>
                <p class="statistique-titre">Matchs programmés</p>
                <h2><?= $totalProgrammes ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">🏆</div>
            <div>
                <p class="statistique-titre">Matchs terminés</p>
                <h2><?= $totalTermines ?></h2>
            </div>
        </div>
    </div>

    <!-- FORMULAIRE DE MODIFICATION -->
    <?php if ($matchEdition): ?>
        <div class="carte">
            <div class="titre-carte">
                <h2>✏️ Modifier le match</h2>
                <p>Modifie les informations de la rencontre sélectionnée.</p>
            </div>

            <form method="POST" action="matchs.php" class="formulaire">
                <input type="hidden" name="action" value="modifier_match_complet">
                <input type="hidden" name="id_match" value="<?= (int) $matchEdition['id_match'] ?>">

                <div class="grille-formulaire">
                    <div class="groupe-formulaire">
                        <label for="edit_id_equipe">Équipe ASC *</label>
                        <select id="edit_id_equipe" name="id_equipe" required>
                            <?php foreach ($equipes as $equipe): ?>
                                <option
                                    value="<?= (int) $equipe['id_equipe'] ?>"
                                    <?= (int) $equipe['id_equipe'] === (int) $matchEdition['id_equipe'] ? 'selected' : '' ?>
                                >
                                    <?= h($equipe['nom_equipe'] . ' - ' . $equipe['categorie']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_adversaire">Adversaire *</label>
                        <input
                            type="text"
                            id="edit_adversaire"
                            name="adversaire"
                            maxlength="150"
                            value="<?= h($matchEdition['adversaire']) ?>"
                            required
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_date_match">Date et heure *</label>
                        <input
                            type="datetime-local"
                            id="edit_date_match"
                            name="date_match"
                            value="<?= h($datePourFormulaire) ?>"
                            required
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_type_lieu">Type de lieu *</label>
                        <select id="edit_type_lieu" name="type_lieu" required>
                            <option value="Domicile" <?= $typeLieuActuel === 'Domicile' ? 'selected' : '' ?>>À domicile</option>
                            <option value="Exterieur" <?= $typeLieuActuel === 'Exterieur' ? 'selected' : '' ?>>À l'extérieur</option>
                        </select>
                    </div>

                    <div class="groupe-formulaire" id="edit_groupe_localite" hidden>
                        <label for="edit_localite">Localité *</label>
                        <select id="edit_localite" name="localite">
                            <option value="">-- Choisir une localité --</option>
                            <?php foreach ($localitesAutorisees as $localiteOption): ?>
                                <option
                                    value="<?= h($localiteOption) ?>"
                                    <?= $localiteActuelle === $localiteOption ? 'selected' : '' ?>
                                >
                                    <?= h($localiteOption === 'Guediawaye'
                                        ? 'Guédiawaye'
                                        : ($localiteOption === 'Autre'
                                            ? 'Autre localité'
                                            : $localiteOption)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire" id="edit_groupe_lieu_domicile">
                        <label for="edit_terrain" id="edit_label_terrain">Terrain exact</label>
                        <input
                            type="text"
                            id="edit_terrain"
                            name="terrain"
                            maxlength="150"
                            value="<?= h($terrainActuel) ?>"
                            placeholder="Ex. Stade municipal"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_statut">Statut *</label>
                        <select id="edit_statut" name="statut" required>
                            <?php foreach ($statutsLibelles as $valeur => $libelle): ?>
                                <option
                                    value="<?= h($valeur) ?>"
                                    <?= $matchEdition['statut'] === $valeur ? 'selected' : '' ?>
                                >
                                    <?= h($libelle) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_buts_asc">Buts ASC</label>
                        <input
                            type="number"
                            id="edit_buts_asc"
                            name="buts_asc"
                            min="0"
                            max="99"
                            value="<?= $matchEdition['buts_asc'] !== null ? (int) $matchEdition['buts_asc'] : '' ?>"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_buts_adversaire">Buts adversaire</label>
                        <input
                            type="number"
                            id="edit_buts_adversaire"
                            name="buts_adversaire"
                            min="0"
                            max="99"
                            value="<?= $matchEdition['buts_adversaire'] !== null ? (int) $matchEdition['buts_adversaire'] : '' ?>"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_notes">Notes complémentaires</label>
                        <textarea id="edit_notes" name="notes" rows="3"><?= h($matchEdition['notes']) ?></textarea>
                    </div>
                </div>

                <div class="actions-formulaire">
                    <button type="submit" class="bouton bouton-jaune">
                        Enregistrer les modifications
                    </button>
                    <a href="matchs.php" class="bouton bouton-secondaire">
                        Annuler
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- FORMULAIRE D'AJOUT -->
    <div class="carte">
        <div class="titre-carte">
            <h2>➕ Programmer un match</h2>
            <p>Renseigne la rencontre, la date et le lieu exact.</p>
        </div>

        <?php if (empty($equipes)): ?>
            <div class="message message-info">
                Aucune équipe active n'est disponible.
                Crée d'abord une équipe dans Gestion sportive.
            </div>
        <?php else: ?>
            <form method="POST" action="matchs.php" class="formulaire">
                <input type="hidden" name="action" value="ajouter_match">

                <div class="grille-formulaire">
                    <div class="groupe-formulaire">
                        <label for="id_equipe">Équipe de l'ASC *</label>
                        <select id="id_equipe" name="id_equipe" required>
                            <option value="">-- Choisir une équipe --</option>
                            <?php foreach ($equipes as $equipe): ?>
                                <option value="<?= (int) $equipe['id_equipe'] ?>">
                                    <?= h($equipe['nom_equipe'] . ' - ' . $equipe['categorie']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="adversaire">Équipe adverse *</label>
                        <input type="text" id="adversaire" name="adversaire" maxlength="150" placeholder="Ex. ASC Pikine" required>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="date_match">Date et heure du match *</label>
                        <input type="datetime-local" id="date_match" name="date_match" required>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="type_lieu">Lieu du match *</label>
                        <select id="type_lieu" name="type_lieu" required>
                            <option value="">-- Choisir --</option>
                            <option value="Domicile">À domicile</option>
                            <option value="Exterieur">À l'extérieur</option>
                        </select>
                    </div>

                    <div class="groupe-formulaire" id="groupe_localite" hidden>
                        <label for="localite">Localité extérieure *</label>
                        <select id="localite" name="localite">
                            <option value="">-- Choisir une localité --</option>
                            <?php foreach ($localitesAutorisees as $localiteOption): ?>
                                <option value="<?= h($localiteOption) ?>">
                                    <?= h($localiteOption === 'Guediawaye'
                                        ? 'Guédiawaye'
                                        : ($localiteOption === 'Autre'
                                            ? 'Autre localité'
                                            : $localiteOption)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="terrain" id="label_terrain">Terrain exact</label>
                        <input type="text" id="terrain" name="terrain" maxlength="150" placeholder="Ex. Stade municipal">
                    </div>

                    <div class="groupe-formulaire" id="groupe_lieu_domicile" hidden>
                        <label>Lieu prévu à domicile</label>
                        <input type="text" value="Terrain de l'ASC Cambérène" readonly>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="notes">Notes complémentaires</label>
                        <textarea id="notes" name="notes" rows="3" placeholder="Informations supplémentaires..."></textarea>
                    </div>
                </div>

                <div class="actions-formulaire">
                    <button type="submit" class="bouton bouton-jaune">
                        Enregistrer le match
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <!-- LISTE DES MATCHS -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📋 Liste des matchs</h2>
            <p>Consulte, modifie ou supprime les rencontres enregistrées.</p>
        </div>

        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Équipe ASC</th>
                        <th>Adversaire</th>
                        <th>Lieu</th>
                        <th>Score</th>
                        <th>Statut</th>
                        <th>Modifier résultat</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($matchs)): ?>
                    <tr>
                        <td colspan="8" class="texte-centre">
                            Aucun match enregistré pour le moment.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($matchs as $match): ?>
                        <tr>
                            <td><?= h(date('d/m/Y H:i', strtotime($match['date_match']))) ?></td>
                            <td>
                                <strong><?= h($match['nom_equipe']) ?></strong><br>
                                <small><?= h($match['categorie']) ?></small>
                            </td>
                            <td><?= h($match['adversaire']) ?></td>
                            <td><?= h($match['lieu'] ?: '—') ?></td>
                            <td>
                                <?php if ($match['buts_asc'] !== null && $match['buts_adversaire'] !== null): ?>
                                    <strong><?= (int) $match['buts_asc'] ?> - <?= (int) $match['buts_adversaire'] ?></strong>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $classeStatut = in_array(
                                    $match['statut'],
                                    ['Programme', 'En cours', 'Termine'],
                                    true
                                ) ? 'badge-actif' : 'badge-inactif';
                                ?>
                                <span class="badge <?= $classeStatut ?>">
                                    <?= h($statutsLibelles[$match['statut']] ?? $match['statut']) ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" action="matchs.php" class="formulaire-match">
                                    <input type="hidden" name="action" value="modifier_match">
                                    <input type="hidden" name="id_match" value="<?= (int) $match['id_match'] ?>">

                                    <label>
                                        Statut
                                        <select name="statut" required>
                                            <?php foreach ($statutsLibelles as $valeur => $libelle): ?>
                                                <option value="<?= h($valeur) ?>" <?= $match['statut'] === $valeur ? 'selected' : '' ?>>
                                                    <?= h($libelle) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label>
                                        Buts ASC
                                        <input type="number" name="buts_asc" min="0" max="99" value="<?= $match['buts_asc'] !== null ? (int) $match['buts_asc'] : '' ?>">
                                    </label>

                                    <label>
                                        Buts adversaire
                                        <input type="number" name="buts_adversaire" min="0" max="99" value="<?= $match['buts_adversaire'] !== null ? (int) $match['buts_adversaire'] : '' ?>">
                                    </label>

                                    <button type="submit" class="bouton bouton-jaune">
                                        Mettre à jour
                                    </button>
                                </form>
                            </td>
                            <td>
                                <div style="display:flex;flex-direction:column;gap:8px;min-width:130px;">
                                    <a href="matchs.php?modifier=<?= (int) $match['id_match'] ?>" class="bouton bouton-secondaire">
                                        ✏️ Modifier le match
                                    </a>

                                    <form method="POST" action="matchs.php" onsubmit="return confirm('Veux-tu vraiment supprimer ce match ? Cette action est définitive.');">
                                        <input type="hidden" name="action" value="supprimer_match">
                                        <input type="hidden" name="id_match" value="<?= (int) $match['id_match'] ?>">
                                        <button type="submit" class="bouton bouton-danger">
                                            🗑️ Supprimer
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</section>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

<script>
function configurerLieu(
    typeId,
    groupeLocaliteId,
    localiteId,
    groupeDomicileId,
    terrainId,
    labelId
) {
    const type = document.getElementById(typeId);
    const groupeLocalite = document.getElementById(groupeLocaliteId);
    const localite = document.getElementById(localiteId);
    const groupeDomicile = document.getElementById(groupeDomicileId);
    const terrain = document.getElementById(terrainId);
    const label = document.getElementById(labelId);

    if (
        !type || !groupeLocalite || !localite ||
        !groupeDomicile || !terrain || !label
    ) {
        return;
    }

    function actualiser() {
        const exterieur = type.value === 'Exterieur';
        const domicile = type.value === 'Domicile';

        groupeLocalite.hidden = !exterieur;
        localite.required = exterieur;
        groupeDomicile.hidden = !domicile;

        label.textContent = exterieur
            ? 'Terrain ou stade exact'
            : 'Terrain exact (facultatif)';

        terrain.placeholder = exterieur
            ? 'Ex. Stade municipal de Pikine'
            : 'Ex. Terrain de l’ASC Cambérène';
    }

    type.addEventListener('change', actualiser);
    actualiser();
}

configurerLieu(
    'type_lieu',
    'groupe_localite',
    'localite',
    'groupe_lieu_domicile',
    'terrain',
    'label_terrain'
);

configurerLieu(
    'edit_type_lieu',
    'edit_groupe_localite',
    'edit_localite',
    'edit_groupe_lieu_domicile',
    'edit_terrain',
    'edit_label_terrain'
);
</script>

</body>
</html>