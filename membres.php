<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';
$recherche = trim($_GET['recherche'] ?? '');
$membreAModifier = null;

/* Protection de l'affichage */
function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

/* Vérifier une date au format AAAA-MM-JJ */
function dateValide($date) {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

$categoriesAutorisees = [
    'Dirigeant',
    'Joueur',
    'Benevole',
    'Sympathisant',
    'Autre'
];

/* ========================================
   TRAITEMENT DES FORMULAIRES
======================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* AJOUTER UN MEMBRE */
    if ($action === 'ajouter' || $action === 'modifier') {
        $idMembre = filter_var(
            $_POST['id_membre'] ?? '',
            FILTER_VALIDATE_INT
        );

        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $telephone = trim($_POST['telephone'] ?? '');
        $adresse = trim($_POST['adresse'] ?? '');
        $dateNaissance = $_POST['date_naissance'] ?? '';
        $dateAdhesion = $_POST['date_adhesion'] ?? '';
        $categorie = $_POST['categorie'] ?? '';

        $naissanceValide = $dateNaissance === ''
            || (dateValide($dateNaissance) && $dateNaissance <= date('Y-m-d'));

        if ($nom === '' || $prenom === '') {
            $message = 'Le nom et le prénom sont obligatoires.';
            $typeMessage = 'erreur';

        } elseif (
            mb_strlen($nom) > 100 ||
            mb_strlen($prenom) > 100 ||
            mb_strlen($telephone) > 30 ||
            mb_strlen($adresse) > 255
        ) {
            $message = 'Un des champs dépasse la longueur autorisée.';
            $typeMessage = 'erreur';

        } elseif (!in_array($categorie, $categoriesAutorisees, true)) {
            $message = 'La catégorie sélectionnée est invalide.';
            $typeMessage = 'erreur';

        } elseif (!dateValide($dateAdhesion)) {
            $message = 'La date d’adhésion est invalide.';
            $typeMessage = 'erreur';

        } elseif ($dateAdhesion > date('Y-m-d')) {
            $message = 'La date d’adhésion ne peut pas être dans le futur.';
            $typeMessage = 'erreur';

        } elseif (!$naissanceValide) {
            $message = 'La date de naissance est invalide.';
            $typeMessage = 'erreur';

        } elseif (
            $dateNaissance !== '' &&
            $dateNaissance > $dateAdhesion
        ) {
            $message = 'La naissance ne peut pas être postérieure à l’adhésion.';
            $typeMessage = 'erreur';

        } elseif (
            $action === 'modifier' &&
            (!$idMembre || $idMembre < 1)
        ) {
            $message = 'Le membre à modifier est invalide.';
            $typeMessage = 'erreur';

        } else {
            try {
                if ($action === 'ajouter') {
                    $numeroMembre = 'ASC-' . date('YmdHis')
                        . '-' . strtoupper(bin2hex(random_bytes(3)));

                    $sql = "INSERT INTO membres
                        (numero_membre, nom, prenom, telephone, adresse,
                         date_naissance, date_adhesion, categorie, statut)
                        VALUES
                        (:numero, :nom, :prenom, :telephone, :adresse,
                         :naissance, :adhesion, :categorie, 'Actif')";

                    $requete = $connexion->prepare($sql);
                    $requete->execute([
                        ':numero' => $numeroMembre,
                        ':nom' => $nom,
                        ':prenom' => $prenom,
                        ':telephone' => $telephone !== '' ? $telephone : null,
                        ':adresse' => $adresse !== '' ? $adresse : null,
                        ':naissance' => $dateNaissance !== '' ? $dateNaissance : null,
                        ':adhesion' => $dateAdhesion,
                        ':categorie' => $categorie
                    ]);

                    header('Location: membres.php?succes=ajout');
                    exit;
                }

                /* MODIFIER UN MEMBRE */
                $requete = $connexion->prepare(
                    "UPDATE membres
                     SET nom = :nom,
                         prenom = :prenom,
                         telephone = :telephone,
                         adresse = :adresse,
                         date_naissance = :naissance,
                         date_adhesion = :adhesion,
                         categorie = :categorie
                     WHERE id_membre = :id"
                );

                $requete->execute([
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':telephone' => $telephone !== '' ? $telephone : null,
                    ':adresse' => $adresse !== '' ? $adresse : null,
                    ':naissance' => $dateNaissance !== '' ? $dateNaissance : null,
                    ':adhesion' => $dateAdhesion,
                    ':categorie' => $categorie,
                    ':id' => $idMembre
                ]);

                if ($requete->rowCount() === 0) {
                    $verification = $connexion->prepare(
                        'SELECT id_membre FROM membres WHERE id_membre = ?'
                    );
                    $verification->execute([$idMembre]);

                    if (!$verification->fetch()) {
                        throw new RuntimeException('Membre introuvable.');
                    }
                }

                header('Location: membres.php?succes=modification');
                exit;

            } catch (Throwable $e) {
                error_log($e->getMessage());
                $message = $action === 'ajouter'
                    ? 'Impossible d’enregistrer le membre.'
                    : 'Impossible de modifier le membre. Vérifie les données.';
                $typeMessage = 'erreur';
            }
        }
    }

    /* CHANGER LE STATUT */
    elseif ($action === 'changer_statut') {
        $idMembre = filter_var(
            $_POST['id_membre'] ?? '',
            FILTER_VALIDATE_INT
        );

        $nouveauStatut = $_POST['statut'] ?? '';

        if (
            $idMembre &&
            in_array($nouveauStatut, ['Actif', 'Inactif'], true)
        ) {
            $requete = $connexion->prepare(
                'UPDATE membres SET statut = ? WHERE id_membre = ?'
            );
            $requete->execute([$nouveauStatut, $idMembre]);

            header('Location: membres.php?succes=statut');
            exit;
        }

        $message = 'Impossible de modifier le statut.';
        $typeMessage = 'erreur';
    }

    /* SUPPRIMER UN MEMBRE */
    elseif ($action === 'supprimer') {
        $idMembre = filter_var(
            $_POST['id_membre'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$idMembre || $idMembre < 1) {
            $message = 'Le membre à supprimer est invalide.';
            $typeMessage = 'erreur';
        } else {
            try {
                $connexion->beginTransaction();

                $requete = $connexion->prepare(
                    'SELECT id_membre FROM membres WHERE id_membre = ? FOR UPDATE'
                );
                $requete->execute([$idMembre]);

                if (!$requete->fetch()) {
                    $connexion->rollBack();
                    header('Location: membres.php?erreur=introuvable');
                    exit;
                }

                /* Vérifier si le membre est enregistré comme joueur */
                $requeteJoueur = $connexion->prepare(
                    'SELECT COUNT(*) FROM joueurs WHERE id_membre = ?'
                );
                $requeteJoueur->execute([$idMembre]);
                $estJoueur = (int) $requeteJoueur->fetchColumn();

                /* Vérifier s'il possède des cotisations enregistrées */
                $requeteCotisations = $connexion->prepare(
                    'SELECT COUNT(*) FROM cotisations WHERE id_membre = ?'
                );
                $requeteCotisations->execute([$idMembre]);
                $aCotisations = (int) $requeteCotisations->fetchColumn();

                if ($estJoueur > 0 || $aCotisations > 0) {
                    $connexion->rollBack();

                    header('Location: membres.php?erreur=lie');
                    exit;
                }

                $suppression = $connexion->prepare(
                    'DELETE FROM membres WHERE id_membre = ?'
                );
                $suppression->execute([$idMembre]);

                $connexion->commit();

                header('Location: membres.php?succes=suppression');
                exit;

            } catch (Throwable $e) {
                if ($connexion->inTransaction()) {
                    $connexion->rollBack();
                }

                error_log($e->getMessage());
                $message = 'Suppression impossible. Vérifie les relations avec les autres données.';
                $typeMessage = 'erreur';
            }
        }
    }
}

/* ========================================
   MESSAGES
======================================== */

$succes = $_GET['succes'] ?? '';
$erreur = $_GET['erreur'] ?? '';

if ($succes === 'ajout') {
    $message = 'Le membre a été ajouté avec succès.';
    $typeMessage = 'succes';
} elseif ($succes === 'modification') {
    $message = 'Les informations du membre ont été modifiées.';
    $typeMessage = 'succes';
} elseif ($succes === 'statut') {
    $message = 'Le statut du membre a été modifié.';
    $typeMessage = 'succes';
} elseif ($succes === 'suppression') {
    $message = 'Le membre a été supprimé.';
    $typeMessage = 'succes';
} elseif ($erreur === 'lie') {
    $message = 'Ce membre possède des données liées (joueur ou cotisations). Pour préserver l’historique, désactive-le au lieu de le supprimer.';
    $typeMessage = 'erreur';
} elseif ($erreur === 'introuvable') {
    $message = 'Le membre demandé est introuvable.';
    $typeMessage = 'erreur';
}

/* ========================================
   CHARGER LE MEMBRE À MODIFIER
======================================== */

if (isset($_GET['modifier']) && ctype_digit((string) $_GET['modifier'])) {
    $requete = $connexion->prepare(
        'SELECT * FROM membres WHERE id_membre = ?'
    );
    $requete->execute([(int) $_GET['modifier']]);
    $membreAModifier = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$membreAModifier) {
        $message = 'Le membre à modifier est introuvable.';
        $typeMessage = 'erreur';
    }
}

/* ========================================
   RECHERCHE DES MEMBRES
======================================== */

$sql = 'SELECT * FROM membres';
$parametres = [];

if ($recherche !== '') {
    $sql .= " WHERE nom LIKE :nom
              OR prenom LIKE :prenom
              OR telephone LIKE :telephone
              OR numero_membre LIKE :numero";

    $terme = '%' . $recherche . '%';
    $parametres = [
        ':nom' => $terme,
        ':prenom' => $terme,
        ':telephone' => $terme,
        ':numero' => $terme
    ];
}

$sql .= ' ORDER BY date_creation DESC, id_membre DESC';

$requete = $connexion->prepare($sql);
$requete->execute($parametres);
$membres = $requete->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques */
$totalActifs = (int) $connexion->query(
    "SELECT COUNT(*) FROM membres WHERE statut = 'Actif'"
)->fetchColumn();

$totalMembres = (int) $connexion->query(
    'SELECT COUNT(*) FROM membres'
)->fetchColumn();

/* Valeurs du formulaire */
$formulaire = $membreAModifier ?: [
    'nom' => '',
    'prenom' => '',
    'telephone' => '',
    'adresse' => '',
    'date_naissance' => '',
    'date_adhesion' => date('Y-m-d'),
    'categorie' => 'Sympathisant'
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des membres - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<div class="contenu-page">
    <div class="bandeau-page">
        <h1>Gestion des membres</h1>
        <p>Enregistre, recherche, modifie et gère les adhérents de l'ASC.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message <?= $typeMessage === 'succes' ? 'message-succes' : 'message-erreur' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <div class="grille-statistiques">
        <div class="statistique">
            <p>👥 Total des membres</p>
            <h2><?= $totalMembres ?></h2>
        </div>
        <div class="statistique">
            <p>✅ Membres actifs</p>
            <h2><?= $totalActifs ?></h2>
        </div>
    </div>

    <div class="carte">
        <h2 class="titre-carte">
            <?= $membreAModifier ? '✏️ Modifier un membre' : '➕ Ajouter un membre' ?>
        </h2>

        <?php if ($membreAModifier): ?>
            <p>
                Modification du membre :
                <strong><?= e($formulaire['prenom'] . ' ' . $formulaire['nom']) ?></strong>
            </p>
        <?php endif; ?>

        <form method="POST" action="membres.php">
            <input
                type="hidden"
                name="action"
                value="<?= $membreAModifier ? 'modifier' : 'ajouter' ?>"
            >

            <?php if ($membreAModifier): ?>
                <input
                    type="hidden"
                    name="id_membre"
                    value="<?= (int) $membreAModifier['id_membre'] ?>"
                >
            <?php endif; ?>

            <div class="grille-formulaire">
                <div class="groupe-formulaire">
                    <label for="nom">Nom *</label>
                    <input type="text" id="nom" name="nom"
                           maxlength="100" required value="<?= e($formulaire['nom']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="prenom">Prénom *</label>
                    <input type="text" id="prenom" name="prenom"
                           maxlength="100" required value="<?= e($formulaire['prenom']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="telephone">Téléphone</label>
                    <input type="tel" id="telephone" name="telephone"
                           maxlength="30" value="<?= e($formulaire['telephone']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="adresse">Adresse ou quartier</label>
                    <input type="text" id="adresse" name="adresse"
                           maxlength="255" value="<?= e($formulaire['adresse']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="date_naissance">Date de naissance</label>
                    <input type="date" id="date_naissance" name="date_naissance"
                           max="<?= date('Y-m-d') ?>"
                           value="<?= e($formulaire['date_naissance']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="date_adhesion">Date d’adhésion *</label>
                    <input type="date" id="date_adhesion" name="date_adhesion"
                           max="<?= date('Y-m-d') ?>" required
                           value="<?= e($formulaire['date_adhesion']) ?>">
                </div>

                <div class="groupe-formulaire">
                    <label for="categorie">Catégorie *</label>
                    <select id="categorie" name="categorie" required>
                        <?php foreach ($categoriesAutorisees as $categorie): ?>
                            <option value="<?= e($categorie) ?>"
                                <?= $formulaire['categorie'] === $categorie ? 'selected' : '' ?>>
                                <?= e($categorie === 'Benevole' ? 'Bénévole' : $categorie) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <p style="margin-top:20px; display:flex; gap:10px; flex-wrap:wrap;">
                <button type="submit" class="bouton bouton-jaune">
                    <?= $membreAModifier ? 'Enregistrer les modifications' : 'Enregistrer le membre' ?>
                </button>

                <?php if ($membreAModifier): ?>
                    <a href="membres.php" class="bouton bouton-secondaire">
                        Annuler
                    </a>
                <?php endif; ?>
            </p>
        </form>
    </div>

    <div class="carte">
        <h2 class="titre-carte">📋 Liste des membres</h2>

        <form method="GET" action="membres.php" class="filtres">
            <div class="groupe-formulaire">
                <label for="recherche">Rechercher un membre</label>
                <input type="search" id="recherche" name="recherche"
                       value="<?= e($recherche) ?>"
                       placeholder="Nom, prénom, téléphone ou numéro">
            </div>
            <button type="submit" class="bouton">Rechercher</button>
            <a href="membres.php" class="bouton bouton-secondaire">Réinitialiser</a>
        </form>

        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>N° membre</th>
                        <th>Nom complet</th>
                        <th>Téléphone</th>
                        <th>Catégorie</th>
                        <th>Adhésion</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($membres)): ?>
                    <tr><td colspan="7">Aucun membre trouvé.</td></tr>
                <?php else: ?>
                    <?php foreach ($membres as $membre): ?>
                        <tr>
                            <td><?= e($membre['numero_membre'] ?? '') ?></td>
                            <td><strong><?= e($membre['prenom'] . ' ' . $membre['nom']) ?></strong></td>
                            <td><?= e($membre['telephone'] ?? '') ?></td>
                            <td><?= e($membre['categorie']) ?></td>
                            <td><?= e(date('d/m/Y', strtotime($membre['date_adhesion']))) ?></td>
                            <td>
                                <span class="badge <?= $membre['statut'] === 'Actif' ? 'badge-actif' : 'badge-inactif' ?>">
                                    <?= e($membre['statut']) ?>
                                </span>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <a class="bouton bouton-secondaire"
                                       href="membres.php?modifier=<?= (int) $membre['id_membre'] ?>">
                                        Modifier
                                    </a>

                                    <form method="POST" action="membres.php"
                                          onsubmit="return confirm('Veux-tu vraiment supprimer ce membre ? Cette action est définitive si aucune donnée ne lui est liée.');">
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id_membre"
                                               value="<?= (int) $membre['id_membre'] ?>">
                                        <button type="submit" class="bouton bouton-danger">
                                            Supprimer
                                        </button>
                                    </form>

                                    <form method="POST" action="membres.php"
                                          onsubmit="return confirm('Confirmer le changement de statut ?');">
                                        <input type="hidden" name="action" value="changer_statut">
                                        <input type="hidden" name="id_membre"
                                               value="<?= (int) $membre['id_membre'] ?>">

                                        <?php if ($membre['statut'] === 'Actif'): ?>
                                            <input type="hidden" name="statut" value="Inactif">
                                            <button type="submit" class="bouton bouton-danger">
                                                Désactiver
                                            </button>
                                        <?php else: ?>
                                            <input type="hidden" name="statut" value="Actif">
                                            <button type="submit" class="bouton">
                                                Réactiver
                                            </button>
                                        <?php endif; ?>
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
</div>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>