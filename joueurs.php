<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';
$joueurAModifier = null;

function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

$postesAutorises = ['Gardien', 'Défenseur', 'Milieu', 'Attaquant'];

function dateInscriptionValide($date) {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

/* =========================================
   1. AJOUTER OU MODIFIER UN JOUEUR
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['ajouter_joueur', 'modifier_joueur'], true)) {
        $idMembre = filter_var(
            $_POST['id_membre'] ?? '',
            FILTER_VALIDATE_INT
        );

        $idEquipe = filter_var(
            $_POST['id_equipe'] ?? '',
            FILTER_VALIDATE_INT
        );

        $idJoueur = filter_var(
            $_POST['id_joueur'] ?? '',
            FILTER_VALIDATE_INT
        );

        $numeroMaillot = trim($_POST['numero_maillot'] ?? '');
        $poste = $_POST['poste'] ?? '';
        $dateInscription = $_POST['date_inscription'] ?? '';

        if ($action === 'ajouter_joueur' &&
            (!$idMembre || $idMembre < 1)) {
            $message = 'Veuillez sélectionner un membre.';
            $typeMessage = 'erreur';

        } elseif (!$idEquipe || $idEquipe < 1) {
            $message = 'Veuillez sélectionner une équipe.';
            $typeMessage = 'erreur';

        } elseif (
            $action === 'modifier_joueur' &&
            (!$idJoueur || $idJoueur < 1)
        ) {
            $message = 'Le joueur à modifier est invalide.';
            $typeMessage = 'erreur';

        } elseif (
            $numeroMaillot !== '' &&
            (
                !ctype_digit($numeroMaillot) ||
                (int) $numeroMaillot < 1 ||
                (int) $numeroMaillot > 99
            )
        ) {
            $message = 'Le numéro de maillot doit être compris entre 1 et 99.';
            $typeMessage = 'erreur';

        } elseif (!in_array($poste, $postesAutorises, true)) {
            $message = 'Veuillez choisir un poste valide.';
            $typeMessage = 'erreur';

        } elseif (!dateInscriptionValide($dateInscription)) {
            $message = 'Veuillez saisir une date d’inscription valide.';
            $typeMessage = 'erreur';

        } elseif ($dateInscription > date('Y-m-d')) {
            $message = 'La date d’inscription ne peut pas être dans le futur.';
            $typeMessage = 'erreur';

        } else {
            try {
                $connexion->beginTransaction();

                if ($action === 'ajouter_joueur') {
                    /* Vérifier le membre */
                    $requete = $connexion->prepare(
                        "SELECT id_membre
                         FROM membres
                         WHERE id_membre = ?
                           AND statut = 'Actif'
                         FOR UPDATE"
                    );
                    $requete->execute([$idMembre]);

                    if (!$requete->fetch()) {
                        throw new RuntimeException(
                            'Le membre sélectionné est introuvable ou inactif.'
                        );
                    }

                    /* Vérifier que le membre n'est pas déjà joueur */
                    $requete = $connexion->prepare(
                        'SELECT id_joueur FROM joueurs WHERE id_membre = ?'
                    );
                    $requete->execute([$idMembre]);

                    if ($requete->fetch()) {
                        throw new RuntimeException(
                            'Ce membre est déjà inscrit comme joueur.'
                        );
                    }

                    /* Enregistrer le joueur */
                    $requete = $connexion->prepare(
                        "INSERT INTO joueurs
                         (id_membre, id_equipe, numero_maillot, poste, date_inscription)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    $requete->execute([
                        $idMembre,
                        $idEquipe,
                        $numeroMaillot !== '' ? (int) $numeroMaillot : null,
                        $poste,
                        $dateInscription
                    ]);

                    $connexion->commit();

                    header('Location: joueurs.php?succes=ajout');
                    exit;
                }

                /* MODIFICATION : retrouver le joueur */
                $requete = $connexion->prepare(
                    'SELECT id_joueur FROM joueurs WHERE id_joueur = ? FOR UPDATE'
                );
                $requete->execute([$idJoueur]);

                if (!$requete->fetch()) {
                    throw new RuntimeException('Le joueur demandé est introuvable.');
                }

                /* Vérifier que la nouvelle équipe est active */
                $requete = $connexion->prepare(
                    "SELECT id_equipe
                     FROM equipes
                     WHERE id_equipe = ?
                       AND statut = 'Active'"
                );
                $requete->execute([$idEquipe]);

                if (!$requete->fetch()) {
                    throw new RuntimeException(
                        'Choisis une équipe active pour ce joueur.'
                    );
                }

                $requete = $connexion->prepare(
                    "UPDATE joueurs
                     SET id_equipe = ?,
                         numero_maillot = ?,
                         poste = ?,
                         date_inscription = ?
                     WHERE id_joueur = ?"
                );

                $requete->execute([
                    $idEquipe,
                    $numeroMaillot !== '' ? (int) $numeroMaillot : null,
                    $poste,
                    $dateInscription,
                    $idJoueur
                ]);

                $connexion->commit();

                header('Location: joueurs.php?succes=modification');
                exit;

            } catch (RuntimeException $ex) {
                if ($connexion->inTransaction()) {
                    $connexion->rollBack();
                }

                $message = $ex->getMessage();
                $typeMessage = 'erreur';

            } catch (Throwable $ex) {
                if ($connexion->inTransaction()) {
                    $connexion->rollBack();
                }

                error_log('Gestion joueur : ' . $ex->getMessage());

                $message = 'Impossible d’enregistrer les modifications. Vérifie les données et réessaie.';
                $typeMessage = 'erreur';
            }
        }
    }

    /* =========================================
       2. RETIRER UN JOUEUR DE L'EFFECTIF
    ========================================= */

    elseif ($action === 'retirer_joueur') {
        $idJoueur = filter_var(
            $_POST['id_joueur'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$idJoueur || $idJoueur < 1) {
            $message = 'Le joueur à retirer est invalide.';
            $typeMessage = 'erreur';

        } else {
            try {
                $requete = $connexion->prepare(
                    'DELETE FROM joueurs WHERE id_joueur = ?'
                );
                $requete->execute([$idJoueur]);

                if ($requete->rowCount() === 0) {
                    header('Location: joueurs.php?erreur=introuvable');
                    exit;
                }

                header('Location: joueurs.php?succes=retrait');
                exit;

            } catch (Throwable $ex) {
                error_log('Retrait joueur : ' . $ex->getMessage());

                $message = 'Impossible de retirer ce joueur. Vérifie les données associées.';
                $typeMessage = 'erreur';
            }
        }
    }
}

/* =========================================
   3. MESSAGES
========================================= */

$succes = $_GET['succes'] ?? '';
$erreur = $_GET['erreur'] ?? '';

if ($succes === 'ajout') {
    $message = 'Le joueur a été inscrit avec succès.';
    $typeMessage = 'succes';
} elseif ($succes === 'modification') {
    $message = 'Les informations du joueur ont été modifiées.';
    $typeMessage = 'succes';
} elseif ($succes === 'retrait') {
    $message = 'Le joueur a été retiré de l’effectif. Son dossier de membre est conservé.';
    $typeMessage = 'succes';
} elseif ($erreur === 'introuvable') {
    $message = 'Le joueur demandé est introuvable ou déjà retiré.';
    $typeMessage = 'erreur';
}

/* =========================================
   4. CHARGER LE JOUEUR À MODIFIER
========================================= */

if (isset($_GET['modifier']) && ctype_digit((string) $_GET['modifier'])) {
    $requete = $connexion->prepare(
        'SELECT j.*, m.nom, m.prenom
         FROM joueurs j
         INNER JOIN membres m ON m.id_membre = j.id_membre
         WHERE j.id_joueur = ?'
    );
    $requete->execute([(int) $_GET['modifier']]);
    $joueurAModifier = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$joueurAModifier) {
        $message = 'Le joueur à modifier est introuvable.';
        $typeMessage = 'erreur';
    }
}

/* =========================================
   5. MEMBRES DISPONIBLES
========================================= */

$requeteMembres = $connexion->query(
    "SELECT m.id_membre, m.numero_membre, m.nom, m.prenom
     FROM membres m
     WHERE m.statut = 'Actif'
       AND NOT EXISTS (
           SELECT 1
           FROM joueurs j
           WHERE j.id_membre = m.id_membre
       )
     ORDER BY m.nom, m.prenom"
);
$membresDisponibles = $requeteMembres->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   6. EQUIPES DISPONIBLES
   En modification, conserver aussi l'équipe actuelle.
========================================= */

$sqlEquipes = "SELECT id_equipe, nom_equipe, categorie, saison, statut
               FROM equipes
               WHERE statut = 'Active'";

if ($joueurAModifier) {
    $sqlEquipes .= " OR id_equipe = " . (int) $joueurAModifier['id_equipe'];
}

$sqlEquipes .= ' ORDER BY nom_equipe';

$requeteEquipes = $connexion->query($sqlEquipes);
$equipesDisponibles = $requeteEquipes->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   7. LISTE DES JOUEURS
========================================= */

$requeteJoueurs = $connexion->query(
    "SELECT j.id_joueur, j.id_equipe, j.numero_maillot,
            j.poste, j.date_inscription,
            m.id_membre, m.numero_membre, m.nom, m.prenom, m.telephone,
            e.nom_equipe, e.categorie, e.saison
     FROM joueurs j
     INNER JOIN membres m ON j.id_membre = m.id_membre
     INNER JOIN equipes e ON j.id_equipe = e.id_equipe
     ORDER BY j.date_inscription DESC, m.nom, m.prenom"
);
$joueurs = $requeteJoueurs->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   8. STATISTIQUES
========================================= */

$totalJoueurs = count($joueurs);
$equipesRepresentees = [];

foreach ($joueurs as $joueur) {
    $equipesRepresentees[$joueur['nom_equipe']] = true;
}

$totalEquipesRepresentees = count($equipesRepresentees);

/* Valeurs du formulaire */
$formulaire = $joueurAModifier ?: [
    'id_equipe' => '',
    'numero_maillot' => '',
    'poste' => '',
    'date_inscription' => date('Y-m-d')
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des joueurs - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="contenu-page">
    <div class="bandeau-page">
        <h1>Gestion des joueurs</h1>
        <p>Inscription, modification et suivi des joueurs de l'ASC Cambérène.</p>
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
                <p class="statistique-titre">Joueurs inscrits</p>
                <h2><?= $totalJoueurs ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">👥</div>
            <div>
                <p class="statistique-titre">Équipes représentées</p>
                <h2><?= $totalEquipesRepresentees ?></h2>
            </div>
        </div>

        <div class="statistique">
            <div class="statistique-icone">📝</div>
            <div>
                <p class="statistique-titre">Membres disponibles</p>
                <h2><?= count($membresDisponibles) ?></h2>
            </div>
        </div>
    </div>

    <!-- FORMULAIRE -->
    <div class="carte">
        <div class="titre-carte">
            <h2><?= $joueurAModifier ? '✏️ Modifier un joueur' : '➕ Inscrire un joueur' ?></h2>
            <p>
                <?= $joueurAModifier
                    ? 'Modifie les informations sportives du joueur.'
                    : 'Choisis un membre déjà enregistré et une équipe active.' ?>
            </p>
        </div>

        <?php if (!$joueurAModifier && empty($membresDisponibles)): ?>
            <div class="message message-info">
                Aucun membre actif disponible. Ajoute d’abord un membre ou vérifie les inscriptions existantes.
            </div>
        <?php endif; ?>

        <?php if (empty($equipesDisponibles)): ?>
            <div class="message message-info">
                Aucune équipe disponible. Crée d’abord une équipe dans « Gestion sportive ».
            </div>
        <?php endif; ?>

        <?php if (
            !empty($equipesDisponibles) &&
            ($joueurAModifier || !empty($membresDisponibles))
        ): ?>
            <form method="POST" action="joueurs.php" class="formulaire">
                <input
                    type="hidden"
                    name="action"
                    value="<?= $joueurAModifier ? 'modifier_joueur' : 'ajouter_joueur' ?>"
                >

                <?php if ($joueurAModifier): ?>
                    <input type="hidden" name="id_joueur"
                           value="<?= (int) $joueurAModifier['id_joueur'] ?>">

                    <div class="groupe-formulaire">
                        <label>Membre</label>
                        <input type="text"
                               value="<?= e($joueurAModifier['prenom'] . ' ' . $joueurAModifier['nom']) ?>"
                               disabled>
                        <small>Le dossier du membre ne sera pas modifié.</small>
                    </div>
                <?php else: ?>
                    <div class="groupe-formulaire">
                        <label for="id_membre">Membre *</label>
                        <select id="id_membre" name="id_membre" required>
                            <option value="">-- Choisir un membre --</option>
                            <?php foreach ($membresDisponibles as $membre): ?>
                                <option value="<?= (int) $membre['id_membre'] ?>">
                                    <?= e($membre['prenom'] . ' ' . $membre['nom']
                                        . ($membre['numero_membre']
                                            ? ' - ' . $membre['numero_membre']
                                            : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="grille-formulaire">
                    <div class="groupe-formulaire">
                        <label for="id_equipe">Équipe *</label>
                        <select id="id_equipe" name="id_equipe" required>
                            <option value="">-- Choisir une équipe --</option>
                            <?php foreach ($equipesDisponibles as $equipe): ?>
                                <option value="<?= (int) $equipe['id_equipe'] ?>"
                                    <?= (int) $formulaire['id_equipe'] === (int) $equipe['id_equipe'] ? 'selected' : '' ?>>
                                    <?= e($equipe['nom_equipe'] . ' - '
                                        . $equipe['categorie']
                                        . ($equipe['saison'] ? ' (' . $equipe['saison'] . ')' : '')
                                        . ($equipe['statut'] !== 'Active' ? ' - Inactive' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="poste">Poste *</label>
                        <select id="poste" name="poste" required>
                            <option value="">-- Choisir un poste --</option>
                            <?php foreach ($postesAutorises as $poste): ?>
                                <option value="<?= e($poste) ?>"
                                    <?= $formulaire['poste'] === $poste ? 'selected' : '' ?>>
                                    <?= e($poste) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="groupe-formulaire">
                        <label for="numero_maillot">Numéro de maillot</label>
                        <input type="number" id="numero_maillot"
                               name="numero_maillot" min="1" max="99"
                               value="<?= e($formulaire['numero_maillot'] ?? '') ?>"
                               placeholder="Ex. 10">
                    </div>

                    <div class="groupe-formulaire">
                        <label for="date_inscription">Date d'inscription *</label>
                        <input type="date" id="date_inscription"
                               name="date_inscription"
                               max="<?= date('Y-m-d') ?>"
                               value="<?= e($formulaire['date_inscription']) ?>"
                               required>
                    </div>
                </div>

                <div class="actions-formulaire" style="margin-top:20px; display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="submit" class="bouton bouton-jaune">
                        <?= $joueurAModifier ? 'Enregistrer les modifications' : 'Enregistrer le joueur' ?>
                    </button>

                    <?php if ($joueurAModifier): ?>
                        <a href="joueurs.php" class="bouton bouton-secondaire">
                            Annuler
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <!-- LISTE DES JOUEURS -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📋 Liste des joueurs</h2>
            <p>Modifie les informations sportives ou retire un joueur de l'effectif.</p>
        </div>

        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>N° membre</th>
                        <th>Nom complet</th>
                        <th>Équipe</th>
                        <th>Catégorie</th>
                        <th>Poste</th>
                        <th>Maillot</th>
                        <th>Téléphone</th>
                        <th>Inscription</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($joueurs)): ?>
                    <tr>
                        <td colspan="9" class="texte-centre">
                            Aucun joueur enregistré pour le moment.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($joueurs as $joueur): ?>
                        <tr>
                            <td><?= e($joueur['numero_membre'] ?? '—') ?></td>
                            <td><strong><?= e($joueur['prenom'] . ' ' . $joueur['nom']) ?></strong></td>
                            <td><?= e($joueur['nom_equipe']) ?></td>
                            <td><?= e($joueur['categorie'] ?? '—') ?></td>
                            <td><?= e($joueur['poste'] ?? '—') ?></td>
                            <td><?= $joueur['numero_maillot'] !== null
                                ? (int) $joueur['numero_maillot']
                                : '—' ?></td>
                            <td><?= e($joueur['telephone'] ?? '—') ?></td>
                            <td><?= e(date('d/m/Y', strtotime($joueur['date_inscription']))) ?></td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <a class="bouton bouton-secondaire"
                                       href="joueurs.php?modifier=<?= (int) $joueur['id_joueur'] ?>">
                                        Modifier
                                    </a>

                                    <form method="POST" action="joueurs.php"
                                          onsubmit="return confirm('Retirer ce joueur de l’effectif ? Son dossier de membre sera conservé.');">
                                        <input type="hidden" name="action" value="retirer_joueur">
                                        <input type="hidden" name="id_joueur"
                                               value="<?= (int) $joueur['id_joueur'] ?>">
                                        <button type="submit" class="bouton bouton-danger">
                                            Retirer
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