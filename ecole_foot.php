<?php
require_once __DIR__ . '/config/connexion.php';
$message = '';
$typeMessage = '';
$categoriesAutorisees = ['U9', 'U11', 'U13', 'U15', 'U17'];
$sexesAutorises = ['Masculin', 'Feminin'];
$statutsAutorises = ['Actif', 'Inactif'];
/* =========================================
   1. INSCRIPTION D'UN ELEVE
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'ajouter_eleve'
) {
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $dateNaissance = $_POST['date_naissance'] ?? '';
    $sexe = $_POST['sexe'] ?? '';
    $categorie = $_POST['categorie'] ?? '';
    $nomParent = trim($_POST['nom_parent'] ?? '');
    $telephoneParent = trim($_POST['telephone_parent'] ?? '');
    $adresse = trim($_POST['adresse'] ?? '');
    $dateInscription = $_POST['date_inscription'] ?? '';
    $entraineur = trim($_POST['entraineur'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $dateNaissanceObj = DateTime::createFromFormat(
        '!Y-m-d',
        $dateNaissance
    );
    $dateInscriptionObj = DateTime::createFromFormat(
        '!Y-m-d',
        $dateInscription
    );
    $dateNaissanceValide = $dateNaissanceObj
        && $dateNaissanceObj->format('Y-m-d') === $dateNaissance;
    $dateInscriptionValide = $dateInscriptionObj
        && $dateInscriptionObj->format('Y-m-d') === $dateInscription;
    if ($nom === '' || $prenom === '') {
        $message = 'Le nom et le prénom sont obligatoires.';
        $typeMessage = 'erreur';
    } elseif (!$dateNaissanceValide) {
        $message = 'La date de naissance est invalide.';
        $typeMessage = 'erreur';
    } elseif ($dateNaissance > date('Y-m-d')) {
        $message = 'La date de naissance ne peut pas être dans le futur.';
        $typeMessage = 'erreur';
    } elseif (!in_array($sexe, $sexesAutorises, true)) {
        $message = 'Choisis un sexe valide.';
        $typeMessage = 'erreur';
    } elseif (!in_array($categorie, $categoriesAutorisees, true)) {
        $message = 'Choisis une catégorie valide.';
        $typeMessage = 'erreur';
    } elseif ($nomParent === '' || $telephoneParent === '') {
        $message = 'Le nom et le téléphone du parent ou tuteur sont obligatoires.';
        $typeMessage = 'erreur';
    } elseif (!$dateInscriptionValide) {
        $message = "La date d'inscription est invalide.";
        $typeMessage = 'erreur';
    } elseif ($dateInscription < $dateNaissance) {
        $message = "La date d'inscription ne peut pas précéder la naissance.";
        $typeMessage = 'erreur';
    } else {
        try {
            $requete = $connexion->prepare(
                "INSERT INTO eleves_foot (
                    nom,
                    prenom,
                    date_naissance,
                    sexe,
                    categorie,
                    nom_parent,
                    telephone_parent,
                    adresse,
                    date_inscription,
                    entraineur,
                    statut,
                    notes
                ) VALUES (
                    :nom,
                    :prenom,
                    :date_naissance,
                    :sexe,
                    :categorie,
                    :nom_parent,
                    :telephone_parent,
                    :adresse,
                    :date_inscription,
                    :entraineur,
                    'Actif',
                    :notes
                )"
            );
            $requete->execute([
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':date_naissance' => $dateNaissance,
                ':sexe' => $sexe,
                ':categorie' => $categorie,
                ':nom_parent' => $nomParent,
                ':telephone_parent' => $telephoneParent,
                ':adresse' => $adresse !== '' ? $adresse : null,
                ':date_inscription' => $dateInscription,
                ':entraineur' => $entraineur !== '' ? $entraineur : null,
                ':notes' => $notes !== '' ? $notes : null
            ]);
            header('Location: ecole_foot.php?succes=ajout');
            exit;
        } catch (PDOException $e) {
            error_log('Erreur inscription école de foot : ' . $e->getMessage());
            $message = "Impossible d'enregistrer le jeune. Vérifie la base de données.";
            $typeMessage = 'erreur';
        }
    }
}
/* =========================================
   2. CHANGER LE STATUT
========================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'changer_statut'
) {
    $idEleve = filter_var(
        $_POST['id_eleve'] ?? '',
        FILTER_VALIDATE_INT
    );
    $statut = $_POST['statut'] ?? '';
    if (
        !$idEleve
        || $idEleve < 1
        || !in_array($statut, $statutsAutorises, true)
    ) {
        header('Location: ecole_foot.php?erreur=statut');
        exit;
    }
    try {
        $requete = $connexion->prepare(
            "UPDATE eleves_foot
             SET statut = :statut
             WHERE id_eleve = :id_eleve"
        );
        $requete->execute([
            ':statut' => $statut,
            ':id_eleve' => $idEleve
        ]);
        header('Location: ecole_foot.php?succes=statut');
        exit;
    } catch (PDOException $e) {
        error_log('Erreur statut élève : ' . $e->getMessage());
        header('Location: ecole_foot.php?erreur=statut');
        exit;
    }
}
/* =========================================
   3. MESSAGES
========================================= */
if (isset($_GET['succes'])) {
    if ($_GET['succes'] === 'ajout') {
        $message = 'Le jeune a été inscrit avec succès.';
        $typeMessage = 'succes';
    } elseif ($_GET['succes'] === 'statut') {
        $message = 'Le statut a été modifié avec succès.';
        $typeMessage = 'succes';
    }
}
if (isset($_GET['erreur']) && $_GET['erreur'] === 'statut') {
    $message = 'Impossible de modifier le statut.';
    $typeMessage = 'erreur';
}
/* =========================================
   4. RECUPERER LES ELEVES
========================================= */
$requete = $connexion->query(
    "SELECT *
     FROM eleves_foot
     ORDER BY date_inscription DESC, nom, prenom"
);
$eleves = $requete->fetchAll(PDO::FETCH_ASSOC);
/* =========================================
   5. STATISTIQUES
========================================= */
$totalEleves = count($eleves);
$totalActifs = 0;
$totalInactifs = 0;
$effectifsCategories = [
    'U9' => 0,
    'U11' => 0,
    'U13' => 0,
    'U15' => 0,
    'U17' => 0
];
foreach ($eleves as $eleve) {
    if ($eleve['statut'] === 'Actif') {
        $totalActifs++;
    } else {
        $totalInactifs++;
    }
    if (isset($effectifsCategories[$eleve['categorie']])) {
        $effectifsCategories[$eleve['categorie']]++;
    }
}
function echapper($valeur)
{
    return htmlspecialchars(
        (string) ($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>École de foot - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>
<?php require_once __DIR__ . '/includes/menu.php'; ?>
<section class="contenu-page">
    <!-- BANDEAU VERT -->
    <div class="bandeau-page">
        <h1>⚽ École de foot</h1>
        <p>
            Gère les inscriptions, les catégories et le suivi
            des jeunes joueurs de l'ASC Cambérène.
        </p>
    </div>
    <!-- MESSAGES -->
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
            <div class="statistique-icone">👦</div>
            <div>
                <p class="statistique-titre">Total des inscrits</p>
                <h2><?= $totalEleves ?></h2>
            </div>
        </div>
        <div class="statistique">
            <div class="statistique-icone">✅</div>
            <div>
                <p class="statistique-titre">Jeunes actifs</p>
                <h2><?= $totalActifs ?></h2>
            </div>
        </div>
        <div class="statistique">
            <div class="statistique-icone">⏸️</div>
            <div>
                <p class="statistique-titre">Jeunes inactifs</p>
                <h2><?= $totalInactifs ?></h2>
            </div>
        </div>
    </div>
    <!-- EFFECTIFS PAR CATEGORIE -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📊 Effectifs par catégorie</h2>
            <p>Nombre de jeunes inscrits dans chaque groupe d'âge.</p>
        </div>
        <div class="grille-statistiques">
            <?php foreach ($effectifsCategories as $categorie => $effectif): ?>
                <div class="statistique">
                    <div class="statistique-icone">⚽</div>
                    <div>
                        <p class="statistique-titre">
                            Catégorie <?= echapper($categorie) ?>
                        </p>
                        <h2><?= $effectif ?></h2>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <!-- FORMULAIRE D'INSCRIPTION -->
    <div class="carte">
        <div class="titre-carte">
            <h2>➕ Inscrire un jeune</h2>
            <p>
                Renseigne les informations du jeune et de son parent
                ou tuteur.
            </p>
        </div>
        <form method="POST" action="ecole_foot.php" class="formulaire">
            <input
                type="hidden"
                name="action"
                value="ajouter_eleve"
            >
            <div class="grille-formulaire">
                <div class="groupe-formulaire">
                    <label for="nom">Nom *</label>
                    <input
                        type="text"
                        id="nom"
                        name="nom"
                        maxlength="100"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="prenom">Prénom *</label>
                    <input
                        type="text"
                        id="prenom"
                        name="prenom"
                        maxlength="100"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="date_naissance">Date de naissance *</label>
                    <input
                        type="date"
                        id="date_naissance"
                        name="date_naissance"
                        max="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="sexe">Sexe *</label>
                    <select id="sexe" name="sexe" required>
                        <option value="">-- Choisir --</option>
                        <option value="Masculin">Masculin</option>
                        <option value="Feminin">Féminin</option>
                    </select>
                </div>
                <div class="groupe-formulaire">
                    <label for="categorie">Catégorie d'âge *</label>
                    <select id="categorie" name="categorie" required>
                        <option value="">-- Choisir une catégorie --</option>
                        <option value="U9">U9</option>
                        <option value="U11">U11</option>
                        <option value="U13">U13</option>
                        <option value="U15">U15</option>
                        <option value="U17">U17</option>
                    </select>
                </div>
                <div class="groupe-formulaire">
                    <label for="date_inscription">Date d'inscription *</label>
                    <input
                        type="date"
                        id="date_inscription"
                        name="date_inscription"
                        value="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="nom_parent">Nom du parent ou tuteur *</label>
                    <input
                        type="text"
                        id="nom_parent"
                        name="nom_parent"
                        maxlength="150"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="telephone_parent">Téléphone du parent *</label>
                    <input
                        type="tel"
                        id="telephone_parent"
                        name="telephone_parent"
                        maxlength="30"
                        placeholder="Ex. 77 123 45 67"
                        required
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="adresse">Adresse</label>
                    <input
                        type="text"
                        id="adresse"
                        name="adresse"
                        maxlength="255"
                        placeholder="Ex. Cambérène"
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="entraineur">Entraîneur</label>
                    <input
                        type="text"
                        id="entraineur"
                        name="entraineur"
                        maxlength="150"
                        placeholder="Nom de l'entraîneur"
                    >
                </div>
                <div class="groupe-formulaire">
                    <label for="notes">Notes complémentaires</label>
                    <textarea
                        id="notes"
                        name="notes"
                        rows="3"
                        placeholder="Informations utiles..."
                    ></textarea>
                </div>
            </div>
            <div class="actions-formulaire">
                <button type="submit" class="bouton bouton-jaune">
                    Enregistrer le jeune
                </button>
            </div>
        </form>
    </div>
    <!-- LISTE DES INSCRITS -->
    <div class="carte">
        <div class="titre-carte">
            <h2>📋 Liste des jeunes inscrits</h2>
            <p>Consulte les informations et modifie le statut des inscrits.</p>
        </div>
        <div class="tableau-conteneur">
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Nom complet</th>
                        <th>Naissance</th>
                        <th>Catégorie</th>
                        <th>Parent / tuteur</th>
                        <th>Téléphone</th>
                        <th>Entraîneur</th>
                        <th>Inscription</th>
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($eleves)): ?>
                    <tr>
                        <td colspan="9" class="texte-centre">
                            Aucun jeune inscrit pour le moment.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($eleves as $eleve): ?>
                        <tr>
                            <td>
                                <strong>
                                    <?= echapper($eleve['prenom'] . ' ' . $eleve['nom']) ?>
                                </strong>
                            </td>
                            <td>
                                <?= echapper(
                                    date('d/m/Y', strtotime($eleve['date_naissance']))
                                ) ?>
                            </td>
                            <td>
                                <span class="badge badge-actif">
                                    <?= echapper($eleve['categorie']) ?>
                                </span>
                            </td>
                            <td>
                                <?= echapper($eleve['nom_parent']) ?>
                            </td>
                            <td>
                                <?= echapper($eleve['telephone_parent']) ?>
                            </td>
                            <td>
                                <?= echapper($eleve['entraineur'] ?: '—') ?>
                            </td>
                            <td>
                                <?= echapper(
                                    date('d/m/Y', strtotime($eleve['date_inscription']))
                                ) ?>
                            </td>
                            <td>
                                <?php if ($eleve['statut'] === 'Actif'): ?>
                                    <span class="badge badge-actif">Actif</span>
                                <?php else: ?>
                                    <span class="badge badge-inactif">Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form
                                    method="POST"
                                    action="ecole_foot.php"
                                    onsubmit="return confirm('Confirmer le changement de statut ?');"
                                >
                                    <input
                                        type="hidden"
                                        name="action"
                                        value="changer_statut"
                                    >
                                    <input
                                        type="hidden"
                                        name="id_eleve"
                                        value="<?= (int) $eleve['id_eleve'] ?>"
                                    >
                                    <?php if ($eleve['statut'] === 'Actif'): ?>
                                        <input
                                            type="hidden"
                                            name="statut"
                                            value="Inactif"
                                        >
                                        <button
                                            type="submit"
                                            class="bouton bouton-secondaire"
                                        >
                                            Désactiver
                                        </button>
                                    <?php else: ?>
                                        <input
                                            type="hidden"
                                            name="statut"
                                            value="Actif"
                                        >
                                        <button
                                            type="submit"
                                            class="bouton bouton-jaune"
                                        >
                                            Réactiver
                                        </button>
                                    <?php endif; ?>
                                </form>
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