<?php
require_once __DIR__ . '/config/connexion.php';
$message = '';
$typeMessage = '';
$partenaireAModifier = null;
function echapper($valeur) {
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
$typesPartenaires = [
    'Sponsor',
    'Entreprise',
    'Association',
    'Institution',
    'Autre'
];
/* ========================================
   AJOUTER OU MODIFIER UN PARTENAIRE
======================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'enregistrer') {
        $id = (int)($_POST['id_partenaire'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        $type = $_POST['type_partenaire'] ?? '';
        $telephone = trim($_POST['telephone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $adresse = trim($_POST['adresse'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        if ($nom === '') {
            $message = 'Le nom du partenaire est obligatoire.';
            $typeMessage = 'erreur';
        } elseif (!in_array($type, $typesPartenaires, true)) {
            $message = 'Sélectionne un type de partenaire valide.';
            $typeMessage = 'erreur';
        } elseif (
            $email !== '' &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $message = 'L’adresse e-mail est invalide.';
            $typeMessage = 'erreur';
        } else {
            try {
                if ($id > 0) {
                    $verification = $connexion->prepare(
                        "SELECT id_partenaire
                         FROM partenaires
                         WHERE id_partenaire = ?"
                    );
                    $verification->execute([$id]);
                    if (!$verification->fetch()) {
                        throw new RuntimeException(
                            'Le partenaire à modifier est introuvable.'
                        );
                    }
                    $sql = "UPDATE partenaires
                            SET nom = ?,
                                type_partenaire = ?,
                                telephone = ?,
                                email = ?,
                                adresse = ?,
                                notes = ?
                            WHERE id_partenaire = ?";
                    $requete = $connexion->prepare($sql);
                    $requete->execute([
                        $nom,
                        $type,
                        $telephone !== '' ? $telephone : null,
                        $email !== '' ? $email : null,
                        $adresse !== '' ? $adresse : null,
                        $notes !== '' ? $notes : null,
                        $id
                    ]);
                    $message = 'Partenaire modifié avec succès.';
                } else {
                    $sql = "INSERT INTO partenaires
                            (
                                nom,
                                type_partenaire,
                                telephone,
                                email,
                                adresse,
                                notes
                            )
                            VALUES (?, ?, ?, ?, ?, ?)";
                    $requete = $connexion->prepare($sql);
                    $requete->execute([
                        $nom,
                        $type,
                        $telephone !== '' ? $telephone : null,
                        $email !== '' ? $email : null,
                        $adresse !== '' ? $adresse : null,
                        $notes !== '' ? $notes : null
                    ]);
                    $message = 'Partenaire ajouté avec succès.';
                }
                $typeMessage = 'succes';
            } catch (RuntimeException $ex) {
                $message = $ex->getMessage();
                $typeMessage = 'erreur';
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $message = 'Erreur lors de l’enregistrement du partenaire.';
                $typeMessage = 'erreur';
            }
        }
    }
    /* ========================================
       SUPPRIMER UN PARTENAIRE
    ======================================== */
    if ($action === 'supprimer') {
        $id = (int)($_POST['id_partenaire'] ?? 0);
        if ($id <= 0) {
            $message = 'Identifiant du partenaire invalide.';
            $typeMessage = 'erreur';
        } else {
            try {
                $connexion->beginTransaction();
                $verification = $connexion->prepare(
                    "SELECT id_partenaire
                     FROM partenaires
                     WHERE id_partenaire = ?
                     FOR UPDATE"
                );
                $verification->execute([$id]);
                if (!$verification->fetch()) {
                    throw new RuntimeException(
                        'Le partenaire est introuvable.'
                    );
                }
                $verificationContributions = $connexion->prepare(
                    "SELECT COUNT(*)
                     FROM contributions
                     WHERE id_partenaire = ?"
                );
                $verificationContributions->execute([$id]);
                $nombreContributions =
                    (int)$verificationContributions->fetchColumn();
                if ($nombreContributions > 0) {
                    throw new RuntimeException(
                        'Suppression impossible : ce partenaire possède des contributions enregistrées.'
                    );
                }
                $suppression = $connexion->prepare(
                    "DELETE FROM partenaires
                     WHERE id_partenaire = ?"
                );
                $suppression->execute([$id]);
                $connexion->commit();
                $message = 'Partenaire supprimé avec succès.';
                $typeMessage = 'succes';
            } catch (Throwable $ex) {
                if ($connexion->inTransaction()) {
                    $connexion->rollBack();
                }
                if ($ex instanceof RuntimeException) {
                    $message = $ex->getMessage();
                } else {
                    error_log($ex->getMessage());
                    $message = 'Impossible de supprimer ce partenaire.';
                }
                $typeMessage = 'erreur';
            }
        }
    }
}
/* ========================================
   RECHERCHE
======================================== */
$recherche = trim($_GET['recherche'] ?? '');
/* ========================================
   CHARGER LE PARTENAIRE À MODIFIER
======================================== */
$idModification = (int)($_GET['modifier'] ?? 0);
if ($idModification > 0) {
    $requete = $connexion->prepare(
        "SELECT *
         FROM partenaires
         WHERE id_partenaire = ?"
    );
    $requete->execute([$idModification]);
    $partenaireAModifier = $requete->fetch(PDO::FETCH_ASSOC);
    if (!$partenaireAModifier) {
        $message = 'Partenaire introuvable.';
        $typeMessage = 'erreur';
    }
}
/* ========================================
   STATISTIQUES
======================================== */
$totalPartenaires = (int)$connexion
    ->query("SELECT COUNT(*) FROM partenaires")
    ->fetchColumn();
$totalSponsors = (int)$connexion
    ->query(
        "SELECT COUNT(*)
         FROM partenaires
         WHERE type_partenaire = 'Sponsor'"
    )
    ->fetchColumn();
$totalEntreprises = (int)$connexion
    ->query(
        "SELECT COUNT(*)
         FROM partenaires
         WHERE type_partenaire = 'Entreprise'"
    )
    ->fetchColumn();
$totalContributions = (int)$connexion
    ->query("SELECT COUNT(*) FROM contributions")
    ->fetchColumn();
/* ========================================
   LISTE DES PARTENAIRES
======================================== */
$sql = "SELECT
            p.*,
            (
                SELECT COUNT(*)
                FROM contributions c
                WHERE c.id_partenaire = p.id_partenaire
            ) AS nombre_contributions
        FROM partenaires p";
$parametres = [];
if ($recherche !== '') {
    $sql .= " WHERE p.nom LIKE :nom
              OR p.type_partenaire LIKE :type
              OR p.telephone LIKE :telephone
              OR p.email LIKE :email";
    $terme = '%' . $recherche . '%';
    $parametres = [
        'nom' => $terme,
        'type' => $terme,
        'telephone' => $terme,
        'email' => $terme
    ];
}
$sql .= " ORDER BY p.id_partenaire DESC";
$requete = $connexion->prepare($sql);
$requete->execute($parametres);
$partenaires = $requete->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partenaires - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>
<?php require_once __DIR__ . '/includes/menu.php'; ?>
<!-- =====================================
     CONTENU DE LA PAGE
     Le menu.php ouvre déjà main.contenu-principal
===================================== -->
<div class="bienvenue">
    <h1>Gestion des partenaires</h1>
    <p>
        Gérez les sponsors, entreprises et organisations
        partenaires de l'ASC Cambérène.
    </p>
</div>
<?php if ($message !== ''): ?>
    <div class="message <?= $typeMessage === 'succes'
        ? 'message-succes'
        : 'message-erreur' ?>">
        <?= echapper($message) ?>
    </div>
<?php endif; ?>
<!-- STATISTIQUES -->
<div class="grille-statistiques">
    <div class="statistique">
        <p>🤝 Total des partenaires</p>
        <h2><?= $totalPartenaires ?></h2>
    </div>
    <div class="statistique">
        <p>🏆 Sponsors</p>
        <h2><?= $totalSponsors ?></h2>
    </div>
    <div class="statistique">
        <p>🏢 Entreprises</p>
        <h2><?= $totalEntreprises ?></h2>
    </div>
    <div class="statistique">
        <p>🎁 Contributions enregistrées</p>
        <h2><?= $totalContributions ?></h2>
    </div>
</div>
<!-- FORMULAIRE -->
<div class="formulaire">
    <h2>
        <?= $partenaireAModifier
            ? 'Modifier un partenaire'
            : 'Ajouter un partenaire' ?>
    </h2>
    <form method="POST" action="partenaires.php">
        <input type="hidden" name="action" value="enregistrer">
        <input
            type="hidden"
            name="id_partenaire"
            value="<?= echapper($partenaireAModifier['id_partenaire'] ?? '') ?>"
        >
        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="nom">Nom du partenaire *</label>
                <input
                    type="text"
                    id="nom"
                    name="nom"
                    maxlength="150"
                    value="<?= echapper($partenaireAModifier['nom'] ?? '') ?>"
                    placeholder="Ex. Entreprise ABC"
                    required
                >
            </div>
            <div class="groupe-formulaire">
                <label for="type_partenaire">Type de partenaire *</label>
                <select id="type_partenaire" name="type_partenaire" required>
                    <?php
                    $typeActuel =
                        $partenaireAModifier['type_partenaire'] ?? 'Sponsor';
                    foreach ($typesPartenaires as $type):
                    ?>
                        <option
                            value="<?= echapper($type) ?>"
                            <?= $typeActuel === $type ? 'selected' : '' ?>
                        >
                            <?= echapper($type) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="groupe-formulaire">
                <label for="telephone">Téléphone</label>
                <input
                    type="tel"
                    id="telephone"
                    name="telephone"
                    maxlength="30"
                    value="<?= echapper($partenaireAModifier['telephone'] ?? '') ?>"
                    placeholder="Ex. 77 000 00 00"
                >
            </div>
            <div class="groupe-formulaire">
                <label for="email">Adresse e-mail</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    value="<?= echapper($partenaireAModifier['email'] ?? '') ?>"
                    placeholder="contact@exemple.com"
                >
            </div>
            <div class="groupe-formulaire">
                <label for="adresse">Adresse</label>
                <input
                    type="text"
                    id="adresse"
                    name="adresse"
                    maxlength="255"
                    value="<?= echapper($partenaireAModifier['adresse'] ?? '') ?>"
                    placeholder="Adresse du partenaire"
                >
            </div>
            <div class="groupe-formulaire">
                <label for="notes">Notes et observations</label>
                <textarea
                    id="notes"
                    name="notes"
                    rows="3"
                    placeholder="Informations complémentaires"
                ><?= echapper($partenaireAModifier['notes'] ?? '') ?></textarea>
            </div>
        </div>
        <p style="margin-top: 20px;">
            <button type="submit" class="bouton">
                <?= $partenaireAModifier
                    ? 'Enregistrer les modifications'
                    : 'Ajouter le partenaire' ?>
            </button>
            <?php if ($partenaireAModifier): ?>
                <a href="partenaires.php" class="bouton bouton-secondaire">
                    Annuler
                </a>
            <?php endif; ?>
        </p>
    </form>
</div>
<!-- RECHERCHE ET HISTORIQUE -->
<div class="carte">
    <h2>Liste des partenaires</h2>
    <form method="GET" action="partenaires.php" class="filtres">
        <div class="groupe-formulaire">
            <label for="recherche">Rechercher un partenaire</label>
            <input
                type="search"
                id="recherche"
                name="recherche"
                value="<?= echapper($recherche) ?>"
                placeholder="Nom, type, téléphone ou e-mail"
            >
        </div>
        <button type="submit" class="bouton">
            Rechercher
        </button>
        <a href="partenaires.php" class="bouton bouton-secondaire">
            Réinitialiser
        </a>
    </form>
    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Nom</th>
                    <th>Type</th>
                    <th>Téléphone</th>
                    <th>E-mail</th>
                    <th>Contributions</th>
                    <th>Date d'ajout</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($partenaires)): ?>
                    <?php foreach ($partenaires as $partenaire): ?>
                        <tr>
                            <td>
                                <?= (int)$partenaire['id_partenaire'] ?>
                            </td>
                            <td>
                                <?= echapper($partenaire['nom']) ?>
                            </td>
                            <td>
                                <?= echapper($partenaire['type_partenaire']) ?>
                            </td>
                            <td>
                                <?= echapper($partenaire['telephone'] ?: '—') ?>
                            </td>
                            <td>
                                <?= echapper($partenaire['email'] ?: '—') ?>
                            </td>
                            <td>
                                <?= (int)$partenaire['nombre_contributions'] ?>
                            </td>
                            <td>
                                <?= !empty($partenaire['date_creation'])
                                    ? echapper(date(
                                        'd/m/Y',
                                        strtotime($partenaire['date_creation'])
                                    ))
                                    : '—' ?>
                            </td>
                            <td>
                                <a
                                    href="partenaires.php?modifier=<?= (int)$partenaire['id_partenaire'] ?>"
                                    class="bouton bouton-secondaire"
                                >
                                    Modifier
                                </a>
                                <?php if ((int)$partenaire['nombre_contributions'] === 0): ?>
                                    <form
                                        method="POST"
                                        action="partenaires.php"
                                        onsubmit="return confirm('Confirmer la suppression de ce partenaire ?');"
                                        style="display:inline-block;"
                                    >
                                        <input
                                            type="hidden"
                                            name="action"
                                            value="supprimer"
                                        >
                                        <input
                                            type="hidden"
                                            name="id_partenaire"
                                            value="<?= (int)$partenaire['id_partenaire'] ?>"
                                        >
                                        <button
                                            type="submit"
                                            class="bouton bouton-danger"
                                        >
                                            Supprimer
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge">
                                        Contributions liées
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">
                            Aucun partenaire trouvé.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <p>
        Nombre de résultats :
        <strong><?= count($partenaires) ?></strong>
    </p>
</div>
<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>