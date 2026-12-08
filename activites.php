<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';

$typesAutorises = [
    'Sportive',
    'Culturelle',
    'Sociale',
    'Administrative',
    'Autre'
];

$statutsAutorises = [
    'Prevue',
    'En cours',
    'Terminee',
    'Annulee'
];

$typesLibelles = [
    'Sportive' => 'Sportive',
    'Culturelle' => 'Culturelle',
    'Sociale' => 'Sociale',
    'Administrative' => 'Administrative',
    'Autre' => 'Autre'
];

$statutsLibelles = [
    'Prevue' => 'Prévue',
    'En cours' => 'En cours',
    'Terminee' => 'Terminée',
    'Annulee' => 'Annulée'
];

function h($valeur)
{
    return htmlspecialchars(
        (string) ($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function montantActivite($montant)
{
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}

function redirigerActivites($parametre)
{
    header('Location: activites.php?' . $parametre);
    exit;
}

function dateActiviteValide($valeur)
{
    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $valeur);

    return $date !== false
        && $date->format('Y-m-d\TH:i') === $valeur;
}

/* =========================================
   1. AJOUTER UNE ACTIVITE
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'ajouter_activite'
) {
    $titre = trim($_POST['titre'] ?? '');
    $type = $_POST['type_activite'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $dateDebut = $_POST['date_debut'] ?? '';
    $dateFin = trim($_POST['date_fin'] ?? '');
    $lieu = trim($_POST['lieu'] ?? '');
    $budget = $_POST['budget_prevu'] ?? '0';
    $responsable = trim($_POST['responsable'] ?? '');

    $debutValide = dateActiviteValide($dateDebut);
    $finValide = $dateFin === '' || dateActiviteValide($dateFin);

    if ($titre === '' || strlen($titre) > 150) {
        $message = 'Le titre est obligatoire et limité à 150 caractères.';
        $typeMessage = 'erreur';
    } elseif (!in_array($type, $typesAutorises, true)) {
        $message = 'Choisis un type d’activité valide.';
        $typeMessage = 'erreur';
    } elseif (!$debutValide || !$finValide) {
        $message = 'Vérifie les dates de début et de fin.';
        $typeMessage = 'erreur';
    } elseif (
        $dateFin !== ''
        && strtotime($dateFin) < strtotime($dateDebut)
    ) {
        $message = 'La date de fin ne peut pas précéder la date de début.';
        $typeMessage = 'erreur';
    } elseif (
        !is_numeric($budget)
        || (float) $budget < 0
        || (float) $budget > 9999999999.99
    ) {
        $message = 'Le budget prévu doit être un montant positif valide.';
        $typeMessage = 'erreur';
    } else {
        try {
            $requete = $connexion->prepare(
                "INSERT INTO activites (
                    titre,
                    type_activite,
                    description,
                    date_debut,
                    date_fin,
                    lieu,
                    budget_prevu,
                    responsable,
                    statut
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Prevue')"
            );

            $requete->execute([
                $titre,
                $type,
                $description !== '' ? $description : null,
                str_replace('T', ' ', $dateDebut) . ':00',
                $dateFin !== ''
                    ? str_replace('T', ' ', $dateFin) . ':00'
                    : null,
                $lieu !== '' ? $lieu : null,
                $budget,
                $responsable !== '' ? $responsable : null
            ]);

            redirigerActivites('succes=ajout');

        } catch (PDOException $e) {
            error_log('Erreur ajout activité : ' . $e->getMessage());
            $message = "Impossible d'enregistrer l'activité.";
            $typeMessage = 'erreur';
        }
    }
}

/* =========================================
   2. MODIFIER UNE ACTIVITE
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'modifier_activite'
) {
    $idActivite = filter_var(
        $_POST['id_activite'] ?? '',
        FILTER_VALIDATE_INT
    );

    $titre = trim($_POST['titre'] ?? '');
    $type = $_POST['type_activite'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $dateDebut = $_POST['date_debut'] ?? '';
    $dateFin = trim($_POST['date_fin'] ?? '');
    $lieu = trim($_POST['lieu'] ?? '');
    $budget = $_POST['budget_prevu'] ?? '0';
    $responsable = trim($_POST['responsable'] ?? '');
    $statut = $_POST['statut'] ?? '';

    $debutValide = dateActiviteValide($dateDebut);
    $finValide = $dateFin === '' || dateActiviteValide($dateFin);

    if (!$idActivite || $idActivite < 1) {
        $message = 'Activité invalide.';
        $typeMessage = 'erreur';
    } elseif ($titre === '' || strlen($titre) > 150) {
        $message = 'Le titre est obligatoire et limité à 150 caractères.';
        $typeMessage = 'erreur';
    } elseif (!in_array($type, $typesAutorises, true)) {
        $message = 'Choisis un type d’activité valide.';
        $typeMessage = 'erreur';
    } elseif (!in_array($statut, $statutsAutorises, true)) {
        $message = 'Choisis un statut valide.';
        $typeMessage = 'erreur';
    } elseif (!$debutValide || !$finValide) {
        $message = 'Vérifie les dates de début et de fin.';
        $typeMessage = 'erreur';
    } elseif (
        $dateFin !== ''
        && strtotime($dateFin) < strtotime($dateDebut)
    ) {
        $message = 'La date de fin ne peut pas précéder la date de début.';
        $typeMessage = 'erreur';
    } elseif (
        !is_numeric($budget)
        || (float) $budget < 0
        || (float) $budget > 9999999999.99
    ) {
        $message = 'Le budget prévu doit être un montant positif valide.';
        $typeMessage = 'erreur';
    } else {
        try {
            $requete = $connexion->prepare(
                "UPDATE activites
                 SET titre = ?,
                     type_activite = ?,
                     description = ?,
                     date_debut = ?,
                     date_fin = ?,
                     lieu = ?,
                     budget_prevu = ?,
                     responsable = ?,
                     statut = ?
                 WHERE id_activite = ?"
            );

            $requete->execute([
                $titre,
                $type,
                $description !== '' ? $description : null,
                str_replace('T', ' ', $dateDebut) . ':00',
                $dateFin !== ''
                    ? str_replace('T', ' ', $dateFin) . ':00'
                    : null,
                $lieu !== '' ? $lieu : null,
                $budget,
                $responsable !== '' ? $responsable : null,
                $statut,
                $idActivite
            ]);

            redirigerActivites('succes=modification');

        } catch (PDOException $e) {
            error_log('Erreur modification activité : ' . $e->getMessage());
            $message = "Impossible de modifier cette activité.";
            $typeMessage = 'erreur';
        }
    }
}

/* =========================================
   3. MODIFIER UNIQUEMENT LE STATUT
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'modifier_statut'
) {
    $idActivite = filter_var(
        $_POST['id_activite'] ?? '',
        FILTER_VALIDATE_INT
    );

    $statut = $_POST['statut'] ?? '';

    if (
        !$idActivite
        || $idActivite < 1
        || !in_array($statut, $statutsAutorises, true)
    ) {
        redirigerActivites('erreur=statut');
    }

    try {
        $requete = $connexion->prepare(
            "UPDATE activites
             SET statut = ?
             WHERE id_activite = ?"
        );

        $requete->execute([$statut, $idActivite]);

        redirigerActivites('succes=statut');

    } catch (PDOException $e) {
        error_log('Erreur statut activité : ' . $e->getMessage());
        redirigerActivites('erreur=statut');
    }
}

/* =========================================
   4. SUPPRIMER UNE ACTIVITE
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'supprimer_activite'
) {
    $idActivite = filter_var(
        $_POST['id_activite'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (!$idActivite || $idActivite < 1) {
        redirigerActivites('erreur=suppression');
    }

    try {
        $requete = $connexion->prepare(
            "DELETE FROM activites WHERE id_activite = ?"
        );

        $requete->execute([$idActivite]);

        if ($requete->rowCount() > 0) {
            redirigerActivites('succes=suppression');
        }

        redirigerActivites('erreur=suppression');

    } catch (PDOException $e) {
        error_log('Erreur suppression activité : ' . $e->getMessage());
        redirigerActivites('erreur=suppression');
    }
}

/* =========================================
   5. MESSAGES
========================================= */
if (isset($_GET['succes'])) {
    if ($_GET['succes'] === 'ajout') {
        $message = "L'activité a été enregistrée avec succès.";
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'modification') {
        $message = "L'activité a été modifiée avec succès.";
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'statut') {
        $message = "Le statut de l'activité a été modifié.";
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'suppression') {
        $message = "L'activité a été supprimée.";
        $typeMessage = 'succes';
    }
}

if (isset($_GET['erreur'])) {
    if ($_GET['erreur'] === 'statut') {
        $message = "Impossible de modifier le statut de cette activité.";
        $typeMessage = 'erreur';
    } elseif ($_GET['erreur'] === 'suppression') {
        $message = "Impossible de supprimer cette activité.";
        $typeMessage = 'erreur';
    }
}

/* =========================================
   6. RECUPERER LES ACTIVITES
========================================= */
$requete = $connexion->query(
    "SELECT *
     FROM activites
     ORDER BY date_debut DESC"
);
$activites = $requete->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   7. ACTIVITE A MODIFIER
========================================= */
$activiteEdition = null;

if (isset($_GET['modifier'])) {
    $idEdition = filter_var(
        $_GET['modifier'],
        FILTER_VALIDATE_INT
    );

    if ($idEdition && $idEdition > 0) {
        $requeteEdition = $connexion->prepare(
            "SELECT * FROM activites WHERE id_activite = ?"
        );
        $requeteEdition->execute([$idEdition]);
        $activiteEdition = $requeteEdition->fetch(PDO::FETCH_ASSOC);

        if (!$activiteEdition) {
            $message = 'Activité introuvable.';
            $typeMessage = 'erreur';
        }
    }
}

/* =========================================
   8. STATISTIQUES
========================================= */
$totalActivites = count($activites);
$totalPrevues = 0;
$totalEnCours = 0;
$totalTerminees = 0;

foreach ($activites as $activite) {
    if ($activite['statut'] === 'Prevue') {
        $totalPrevues++;
    } elseif ($activite['statut'] === 'En cours') {
        $totalEnCours++;
    } elseif ($activite['statut'] === 'Terminee') {
        $totalTerminees++;
    }
}

$dateDebutEdition = $activiteEdition
    ? date('Y-m-d\TH:i', strtotime($activiteEdition['date_debut']))
    : '';

$dateFinEdition = (
    $activiteEdition
    && !empty($activiteEdition['date_fin'])
)
    ? date('Y-m-d\TH:i', strtotime($activiteEdition['date_fin']))
    : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activités - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="contenu-page">

    <div class="bandeau-page">
        <h1>🎭 Activités culturelles et sociales</h1>
        <p>
            Organise les activités sportives, culturelles, sociales
            et administratives de l'ASC Cambérène.
        </p>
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
                <p class="statistique-titre">Total des activités</p>
                <h2><?= $totalActivites ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">⏳</div>
            <div>
                <p class="statistique-titre">Activités prévues</p>
                <h2><?= $totalPrevues ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">🔄</div>
            <div>
                <p class="statistique-titre">Activités en cours</p>
                <h2><?= $totalEnCours ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">✅</div>
            <div>
                <p class="statistique-titre">Activités terminées</p>
                <h2><?= $totalTerminees ?></h2>
            </div>
        </div>
    </div>

    <!-- FORMULAIRE DE MODIFICATION -->
    <?php if ($activiteEdition): ?>
        <div class="carte">
            <div class="titre-carte">
                <h2>✏️ Modifier une activité</h2>
                <p>Les informations actuelles sont déjà remplies.</p>
            </div>

            <form method="POST" action="activites.php" class="formulaire">
                <input type="hidden" name="action" value="modifier_activite">
                <input type="hidden" name="id_activite" value="<?= (int) $activiteEdition['id_activite'] ?>">

                <div class="grille-formulaire">
                    <div class="groupe-formulaire">
                        <label for="edit_titre">Titre de l'activité *</label>
                        <input
                            type="text"
                            id="edit_titre"
                            name="titre"
                            maxlength="150"
                            value="<?= h($activiteEdition['titre']) ?>"
                            required
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_type_activite">Type d'activité *</label>
                        <select id="edit_type_activite" name="type_activite" required>
                            <?php foreach ($typesLibelles as $valeur => $libelle): ?>
                                <option
                                    value="<?= h($valeur) ?>"
                                    <?= $activiteEdition['type_activite'] === $valeur ? 'selected' : '' ?>
                                >
                                    <?= h($libelle) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_date_debut">Date et heure de début *</label>
                        <input
                            type="datetime-local"
                            id="edit_date_debut"
                            name="date_debut"
                            value="<?= h($dateDebutEdition) ?>"
                            required
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_date_fin">Date et heure de fin</label>
                        <input
                            type="datetime-local"
                            id="edit_date_fin"
                            name="date_fin"
                            value="<?= h($dateFinEdition) ?>"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_lieu">Lieu</label>
                        <input
                            type="text"
                            id="edit_lieu"
                            name="lieu"
                            maxlength="150"
                            value="<?= h($activiteEdition['lieu']) ?>"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_responsable">Responsable</label>
                        <input
                            type="text"
                            id="edit_responsable"
                            name="responsable"
                            maxlength="150"
                            value="<?= h($activiteEdition['responsable']) ?>"
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_budget_prevu">Budget prévu (FCFA) *</label>
                        <input
                            type="number"
                            id="edit_budget_prevu"
                            name="budget_prevu"
                            min="0"
                            max="9999999999.99"
                            step="0.01"
                            value="<?= h($activiteEdition['budget_prevu']) ?>"
                            required
                        >
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_statut">Statut *</label>
                        <select id="edit_statut" name="statut" required>
                            <?php foreach ($statutsLibelles as $valeur => $libelle): ?>
                                <option
                                    value="<?= h($valeur) ?>"
                                    <?= $activiteEdition['statut'] === $valeur ? 'selected' : '' ?>
                                >
                                    <?= h($libelle) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="edit_description">Description</label>
                        <textarea
                            id="edit_description"
                            name="description"
                            rows="3"
                        ><?= h($activiteEdition['description']) ?></textarea>
                    </div>
                </div>

                <div class="actions-formulaire">
                    <button type="submit" class="bouton bouton-jaune">
                        Enregistrer les modifications
                    </button>

                    <a href="activites.php" class="bouton bouton-secondaire">
                        Annuler
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- FORMULAIRE D'AJOUT -->
    <div class="carte">
        <div class="titre-carte">
            <h2>➕ Ajouter une activité</h2>
            <p>Complète les informations de l'activité à organiser.</p>
        </div>

        <form method="POST" action="activites.php" class="formulaire">
            <input type="hidden" name="action" value="ajouter_activite">

            <div class="grille-formulaire">
                <div class="groupe-formulaire">
                    <label for="titre">Titre de l'activité *</label>
                    <input
                        type="text"
                        id="titre"
                        name="titre"
                        maxlength="150"
                        placeholder="Ex. Journée de nettoyage"
                        required
                    >
                </div>

                <div class="groupe-formulaire">
                    <label for="type_activite">Type d'activité *</label>
                    <select id="type_activite" name="type_activite" required>
                        <option value="">-- Choisir un type --</option>
                        <?php foreach ($typesLibelles as $valeur => $libelle): ?>
                            <option value="<?= h($valeur) ?>">
                                <?= h($libelle) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="groupe-formulaire">
                    <label for="date_debut">Date et heure de début *</label>
                    <input type="datetime-local" id="date_debut" name="date_debut" required>
                </div>

                <div class="groupe-formulaire">
                    <label for="date_fin">Date et heure de fin</label>
                    <input type="datetime-local" id="date_fin" name="date_fin">
                </div>

                <div class="groupe-formulaire">
                    <label for="lieu">Lieu</label>
                    <input type="text" id="lieu" name="lieu" maxlength="150" placeholder="Ex. Cambérène">
                </div>

                <div class="groupe-formulaire">
                    <label for="responsable">Responsable</label>
                    <input type="text" id="responsable" name="responsable" maxlength="150" placeholder="Nom du responsable">
                </div>

                <div class="groupe-formulaire">
                    <label for="budget_prevu">Budget prévu (FCFA) *</label>
                    <input
                        type="number"
                        id="budget_prevu"
                        name="budget_prevu"
                        min="0"
                        max="9999999999.99"
                        step="0.01"
                        value="0"
                        required
                    >
                </div>

                <div class="groupe-formulaire">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="3" placeholder="Décris l'activité..."></textarea>
                </div>
            </div>

            <div class="actions-formulaire">
                <button type="submit" class="bouton bouton-jaune">
                    Enregistrer l'activité
                </button>
            </div>
        </form>
    </div>

    <!-- TABLEAU DES ACTIVITES -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📋 Liste des activités</h2>
            <p>Modifie les informations, change le statut ou supprime une activité.</p>
        </div>

        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Titre</th>
                        <th>Type</th>
                        <th>Date de début</th>
                        <th>Lieu</th>
                        <th>Responsable</th>
                        <th>Budget prévu</th>
                        <th>Statut</th>
                        <th>Changer le statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (empty($activites)): ?>
                    <tr>
                        <td colspan="9" class="texte-centre">
                            Aucune activité enregistrée pour le moment.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activites as $activite): ?>
                        <tr>
                            <td>
                                <strong><?= h($activite['titre']) ?></strong>

                                <?php if (!empty($activite['description'])): ?>
                                    <br>
                                    <small><?= h($activite['description']) ?></small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= h($typesLibelles[$activite['type_activite']] ?? $activite['type_activite']) ?>
                            </td>

                            <td>
                                <?= h(date('d/m/Y H:i', strtotime($activite['date_debut']))) ?>
                            </td>

                            <td><?= h($activite['lieu'] ?: '—') ?></td>
                            <td><?= h($activite['responsable'] ?: '—') ?></td>

                            <td>
                                <?= h(montantActivite($activite['budget_prevu'])) ?>
                            </td>

                            <td>
                                <?php
                                $classeBadge = in_array(
                                    $activite['statut'],
                                    ['Prevue', 'En cours'],
                                    true
                                ) ? 'badge-actif' : 'badge-inactif';
                                ?>

                                <span class="badge <?= $classeBadge ?>">
                                    <?= h($statutsLibelles[$activite['statut']] ?? $activite['statut']) ?>
                                </span>
                            </td>

                            <td>
                                <form method="POST" action="activites.php" class="formulaire-match">
                                    <input type="hidden" name="action" value="modifier_statut">
                                    <input type="hidden" name="id_activite" value="<?= (int) $activite['id_activite'] ?>">

                                    <label for="statut_<?= (int) $activite['id_activite'] ?>">
                                        Nouveau statut
                                    </label>

                                    <select
                                        id="statut_<?= (int) $activite['id_activite'] ?>"
                                        name="statut"
                                        required
                                    >
                                        <?php foreach ($statutsLibelles as $valeur => $libelle): ?>
                                            <option
                                                value="<?= h($valeur) ?>"
                                                <?= $activite['statut'] === $valeur ? 'selected' : '' ?>
                                            >
                                                <?= h($libelle) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <button type="submit" class="bouton bouton-jaune">
                                        Mettre à jour
                                    </button>
                                </form>
                            </td>

                            <td>
                                <div style="display:flex;flex-direction:column;gap:8px;min-width:130px;">
                                    <a
                                        href="activites.php?modifier=<?= (int) $activite['id_activite'] ?>"
                                        class="bouton bouton-secondaire"
                                    >
                                        ✏️ Modifier
                                    </a>

                                    <form
                                        method="POST"
                                        action="activites.php"
                                        onsubmit="return confirm('Veux-tu vraiment supprimer cette activité ? Cette action est définitive.');"
                                    >
                                        <input type="hidden" name="action" value="supprimer_activite">
                                        <input type="hidden" name="id_activite" value="<?= (int) $activite['id_activite'] ?>">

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

</body>
</html>