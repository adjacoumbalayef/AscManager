<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';
$equipeAModifier = null;

function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

$categoriesAutorisees = ['Senior', 'Junior', 'Cadet'];

/* =========================================
   1. TRAITEMENT DES ACTIONS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* AJOUTER OU MODIFIER UNE ÉQUIPE */
    if (in_array($action, ['ajouter_equipe', 'modifier_equipe'], true)) {
        $idEquipe = filter_var(
            $_POST['id_equipe'] ?? '',
            FILTER_VALIDATE_INT
        );

        $nomEquipe = trim($_POST['nom_equipe'] ?? '');
        $categorie = $_POST['categorie'] ?? '';
        $saison = trim($_POST['saison'] ?? '');
        $entraineur = trim($_POST['entraineur'] ?? '');
        $telephone = trim($_POST['telephone_entraineur'] ?? '');

        if ($action === 'modifier_equipe' && (!$idEquipe || $idEquipe < 1)) {
            $message = 'L’équipe à modifier est invalide.';
            $typeMessage = 'erreur';

        } elseif ($nomEquipe === '') {
            $message = 'Le nom de l’équipe est obligatoire.';
            $typeMessage = 'erreur';

        } elseif (mb_strlen($nomEquipe) > 120) {
            $message = 'Le nom de l’équipe est trop long.';
            $typeMessage = 'erreur';

        } elseif (!in_array($categorie, $categoriesAutorisees, true)) {
            $message = 'Veuillez choisir une catégorie valide.';
            $typeMessage = 'erreur';

        } elseif (
            mb_strlen($saison) > 30 ||
            mb_strlen($entraineur) > 150 ||
            mb_strlen($telephone) > 30
        ) {
            $message = 'Un des champs dépasse la longueur autorisée.';
            $typeMessage = 'erreur';

        } else {
            try {
                if ($action === 'ajouter_equipe') {
                    $requete = $connexion->prepare(
                        "INSERT INTO equipes (
                            nom_equipe, categorie, saison,
                            entraineur, telephone_entraineur, statut
                        ) VALUES (
                            :nom, :categorie, :saison,
                            :entraineur, :telephone, 'Active'
                        )"
                    );

                    $requete->execute([
                        ':nom' => $nomEquipe,
                        ':categorie' => $categorie,
                        ':saison' => $saison !== '' ? $saison : null,
                        ':entraineur' => $entraineur !== '' ? $entraineur : null,
                        ':telephone' => $telephone !== '' ? $telephone : null
                    ]);

                    header('Location: sport.php?succes=ajout');
                    exit;
                }

                /* MODIFIER UNE ÉQUIPE */
                $verification = $connexion->prepare(
                    'SELECT id_equipe FROM equipes WHERE id_equipe = ?'
                );
                $verification->execute([$idEquipe]);

                if (!$verification->fetch()) {
                    throw new RuntimeException('L’équipe demandée est introuvable.');
                }

                $requete = $connexion->prepare(
                    "UPDATE equipes
                     SET nom_equipe = :nom,
                         categorie = :categorie,
                         saison = :saison,
                         entraineur = :entraineur,
                         telephone_entraineur = :telephone
                     WHERE id_equipe = :id"
                );

                $requete->execute([
                    ':nom' => $nomEquipe,
                    ':categorie' => $categorie,
                    ':saison' => $saison !== '' ? $saison : null,
                    ':entraineur' => $entraineur !== '' ? $entraineur : null,
                    ':telephone' => $telephone !== '' ? $telephone : null,
                    ':id' => $idEquipe
                ]);

                header('Location: sport.php?succes=modification');
                exit;

            } catch (Throwable $ex) {
                error_log('Gestion équipe : ' . $ex->getMessage());

                $message = $action === 'ajouter_equipe'
                    ? 'Impossible d’enregistrer l’équipe. Vérifie les données.'
                    : 'Impossible de modifier l’équipe. Vérifie les données.';

                $typeMessage = 'erreur';
            }
        }
    }

    /* ACTIVER OU DÉSACTIVER */
    elseif ($action === 'changer_statut') {
        $idEquipe = filter_var(
            $_POST['id_equipe'] ?? '',
            FILTER_VALIDATE_INT
        );
        $statut = $_POST['statut'] ?? '';

        if (
            !$idEquipe ||
            $idEquipe < 1 ||
            !in_array($statut, ['Active', 'Inactive'], true)
        ) {
            header('Location: sport.php?erreur=statut');
            exit;
        }

        try {
            $requete = $connexion->prepare(
                'UPDATE equipes SET statut = ? WHERE id_equipe = ?'
            );
            $requete->execute([$statut, $idEquipe]);

            header('Location: sport.php?succes=statut');
            exit;

        } catch (Throwable $ex) {
            error_log('Changement statut équipe : ' . $ex->getMessage());
            header('Location: sport.php?erreur=statut');
            exit;
        }
    }

    /* SUPPRIMER UNE ÉQUIPE SANS DONNÉES ASSOCIÉES */
    elseif ($action === 'supprimer_equipe') {
        $idEquipe = filter_var(
            $_POST['id_equipe'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$idEquipe || $idEquipe < 1) {
            header('Location: sport.php?erreur=suppression');
            exit;
        }

        try {
            $connexion->beginTransaction();

            $requete = $connexion->prepare(
                'SELECT id_equipe FROM equipes WHERE id_equipe = ? FOR UPDATE'
            );
            $requete->execute([$idEquipe]);

            if (!$requete->fetch()) {
                $connexion->rollBack();
                header('Location: sport.php?erreur=introuvable');
                exit;
            }

            $requete = $connexion->prepare(
                'SELECT COUNT(*) FROM joueurs WHERE id_equipe = ?'
            );
            $requete->execute([$idEquipe]);
            $nombreJoueurs = (int) $requete->fetchColumn();

            $requete = $connexion->prepare(
                'SELECT COUNT(*) FROM matchs WHERE id_equipe = ?'
            );
            $requete->execute([$idEquipe]);
            $nombreMatchs = (int) $requete->fetchColumn();

            if ($nombreJoueurs > 0 || $nombreMatchs > 0) {
                $connexion->rollBack();
                header('Location: sport.php?erreur=liee');
                exit;
            }

            $requete = $connexion->prepare(
                'DELETE FROM equipes WHERE id_equipe = ?'
            );
            $requete->execute([$idEquipe]);

            $connexion->commit();

            header('Location: sport.php?succes=suppression');
            exit;

        } catch (Throwable $ex) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }

            error_log('Suppression équipe : ' . $ex->getMessage());
            header('Location: sport.php?erreur=suppression');
            exit;
        }
    }
}

/* =========================================
   2. MESSAGES
========================================= */

$succes = $_GET['succes'] ?? '';
$erreur = $_GET['erreur'] ?? '';

if ($succes === 'ajout') {
    $message = 'L’équipe a été ajoutée avec succès.';
    $typeMessage = 'succes';
} elseif ($succes === 'modification') {
    $message = 'Les informations de l’équipe ont été modifiées.';
    $typeMessage = 'succes';
} elseif ($succes === 'statut') {
    $message = 'Le statut de l’équipe a été modifié.';
    $typeMessage = 'succes';
} elseif ($succes === 'suppression') {
    $message = 'L’équipe a été supprimée.';
    $typeMessage = 'succes';
} elseif ($erreur === 'statut') {
    $message = 'Impossible de modifier le statut de cette équipe.';
    $typeMessage = 'erreur';
} elseif ($erreur === 'liee') {
    $message = 'Cette équipe possède des joueurs ou des matchs. Désactive-la plutôt que de la supprimer.';
    $typeMessage = 'erreur';
} elseif ($erreur === 'introuvable') {
    $message = 'L’équipe demandée est introuvable.';
    $typeMessage = 'erreur';
} elseif ($erreur === 'suppression') {
    $message = 'La suppression a échoué. Vérifie les relations avec les autres données.';
    $typeMessage = 'erreur';
}

/* =========================================
   3. ÉQUIPE À MODIFIER
========================================= */

if (isset($_GET['modifier']) && ctype_digit((string) $_GET['modifier'])) {
    $requete = $connexion->prepare(
        'SELECT * FROM equipes WHERE id_equipe = ?'
    );
    $requete->execute([(int) $_GET['modifier']]);
    $equipeAModifier = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$equipeAModifier) {
        $message = 'L’équipe à modifier est introuvable.';
        $typeMessage = 'erreur';
    }
}

/* =========================================
   4. LISTE DES ÉQUIPES
========================================= */

$requeteEquipes = $connexion->query(
    "SELECT e.id_equipe, e.nom_equipe, e.categorie, e.saison,
            e.entraineur, e.telephone_entraineur, e.statut, e.date_creation,
            (SELECT COUNT(*) FROM joueurs j
             WHERE j.id_equipe = e.id_equipe) AS nombre_joueurs,
            (SELECT COUNT(*) FROM matchs m
             WHERE m.id_equipe = e.id_equipe) AS nombre_matchs
     FROM equipes e
     ORDER BY e.date_creation DESC, e.id_equipe DESC"
);
$equipes = $requeteEquipes->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   5. STATISTIQUES
========================================= */

$totalEquipes = count($equipes);
$totalActives = 0;
$totalInactives = 0;

foreach ($equipes as $equipe) {
    if ($equipe['statut'] === 'Active') {
        $totalActives++;
    } else {
        $totalInactives++;
    }
}

$formulaire = $equipeAModifier ?: [
    'nom_equipe' => '',
    'categorie' => '',
    'saison' => '',
    'entraineur' => '',
    'telephone_entraineur' => ''
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion sportive - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="contenu-page">
    <div class="bandeau-page">
        <h1>Gestion sportive</h1>
        <p>Gère les équipes sportives de l’ASC Cambérène.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message <?= $typeMessage === 'succes' ? 'message-succes' : 'message-erreur' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <div class="grille-statistiques">
        <div class="statistique">
            <div class="statistique-icone">⚽</div>
            <div>
                <p class="statistique-titre">Total des équipes</p>
                <h2><?= $totalEquipes ?></h2>
            </div>
        </div>
        <div class="statistique">
            <div class="statistique-icone">✅</div>
            <div>
                <p class="statistique-titre">Équipes actives</p>
                <h2><?= $totalActives ?></h2>
            </div>
        </div>
        <div class="statistique">
            <div class="statistique-icone">⏸️</div>
            <div>
                <p class="statistique-titre">Équipes inactives</p>
                <h2><?= $totalInactives ?></h2>
            </div>
        </div>
    </div>

    <!-- FORMULAIRE -->
    <div class="carte">
        <div class="titre-carte">
            <h2><?= $equipeAModifier ? '✏️ Modifier une équipe' : '➕ Ajouter une équipe' ?></h2>
            <p>Renseigne les informations de l’équipe.</p>
        </div>

        <form method="POST" action="sport.php" class="formulaire">
            <input type="hidden" name="action"
                   value="<?= $equipeAModifier ? 'modifier_equipe' : 'ajouter_equipe' ?>">

            <?php if ($equipeAModifier): ?>
                <input type="hidden" name="id_equipe"
                       value="<?= (int) $equipeAModifier['id_equipe'] ?>">
            <?php endif; ?>

            <div class="grille-formulaire">
                <div class="groupe-formulaire">
                    <label for="nom_equipe">Nom de l’équipe *</label>
                    <input type="text" id="nom_equipe" name="nom_equipe"
                           maxlength="120" required
                           value="<?= e($formulaire['nom_equipe']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="categorie">Catégorie *</label>
                    <select id="categorie" name="categorie" required>
                        <option value="">-- Choisir une catégorie --</option>
                        <?php foreach ($categoriesAutorisees as $categorie): ?>
                            <option value="<?= e($categorie) ?>"
                                <?= $formulaire['categorie'] === $categorie ? 'selected' : '' ?>>
                                <?= e($categorie) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="groupe-formulaire">
                    <label for="saison">Saison sportive</label>
                    <input type="text" id="saison" name="saison"
                           maxlength="30" placeholder="Ex. 2026-2027"
                           value="<?= e($formulaire['saison']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="entraineur">Nom de l’entraîneur</label>
                    <input type="text" id="entraineur" name="entraineur"
                           maxlength="150"
                           value="<?= e($formulaire['entraineur']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="telephone_entraineur">Téléphone de l’entraîneur</label>
                    <input type="tel" id="telephone_entraineur"
                           name="telephone_entraineur" maxlength="30"
                           value="<?= e($formulaire['telephone_entraineur']) ?>">
                </div>
            </div>

            <div class="actions-formulaire" style="margin-top:20px; display:flex; gap:10px; flex-wrap:wrap;">
                <button type="submit" class="bouton bouton-jaune">
                    <?= $equipeAModifier ? 'Enregistrer les modifications' : 'Enregistrer l’équipe' ?>
                </button>

                <?php if ($equipeAModifier): ?>
                    <a href="sport.php" class="bouton bouton-secondaire">Annuler</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- TABLEAU -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📋 Liste des équipes</h2>
            <p>Modifie, désactive, réactive ou supprime les équipes non utilisées.</p>
        </div>

        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Équipe</th>
                        <th>Catégorie</th>
                        <th>Saison</th>
                        <th>Entraîneur</th>
                        <th>Téléphone</th>
                        <th>Joueurs</th>
                        <th>Matchs</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($equipes)): ?>
                    <tr><td colspan="9" class="texte-centre">Aucune équipe enregistrée.</td></tr>
                <?php else: ?>
                    <?php foreach ($equipes as $equipe): ?>
                        <tr>
                            <td><strong><?= e($equipe['nom_equipe']) ?></strong></td>
                            <td><?= e($equipe['categorie']) ?></td>
                            <td><?= e($equipe['saison'] ?? '—') ?></td>
                            <td><?= e($equipe['entraineur'] ?? '—') ?></td>
                            <td><?= e($equipe['telephone_entraineur'] ?? '—') ?></td>
                            <td><?= (int) $equipe['nombre_joueurs'] ?></td>
                            <td><?= (int) $equipe['nombre_matchs'] ?></td>
                            <td>
                                <span class="badge <?= $equipe['statut'] === 'Active' ? 'badge-actif' : 'badge-inactif' ?>">
                                    <?= e($equipe['statut']) ?>
                                </span>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <a class="bouton bouton-secondaire"
                                       href="sport.php?modifier=<?= (int) $equipe['id_equipe'] ?>">
                                        Modifier
                                    </a>

                                    <form method="POST" action="sport.php"
                                          onsubmit="return confirm('Confirmer le changement de statut de cette équipe ?');">
                                        <input type="hidden" name="action" value="changer_statut">
                                        <input type="hidden" name="id_equipe"
                                               value="<?= (int) $equipe['id_equipe'] ?>">

                                        <?php if ($equipe['statut'] === 'Active'): ?>
                                            <input type="hidden" name="statut" value="Inactive">
                                            <button type="submit" class="bouton bouton-secondaire">
                                                Désactiver
                                            </button>
                                        <?php else: ?>
                                            <input type="hidden" name="statut" value="Active">
                                            <button type="submit" class="bouton bouton-jaune">
                                                Réactiver
                                            </button>
                                        <?php endif; ?>
                                    </form>

                                    <form method="POST" action="sport.php"
                                          onsubmit="return confirm('Supprimer définitivement cette équipe ? La suppression sera refusée si elle possède des joueurs ou des matchs.');">
                                        <input type="hidden" name="action" value="supprimer_equipe">
                                        <input type="hidden" name="id_equipe"
                                               value="<?= (int) $equipe['id_equipe'] ?>">
                                        <button type="submit" class="bouton bouton-danger">
                                            Supprimer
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