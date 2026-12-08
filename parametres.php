<?php
require_once __DIR__ . '/config/connexion.php';
$message = '';
$typeMessage = '';
/* Création du dossier des logos */
$dossierLogos = __DIR__ . '/uploads/logos/';
if (!is_dir($dossierLogos)) {
    mkdir($dossierLogos, 0775, true);
}
/* Récupération des paramètres */
$requete = $connexion->query(
    "SELECT * FROM parametres ORDER BY id_parametre ASC LIMIT 1"
);
$parametres = $requete->fetch(PDO::FETCH_ASSOC);
/* Création des paramètres par défaut si nécessaire */
if (!$parametres) {
    $connexion->exec(
        "INSERT INTO parametres
        (nom_association, adresse, telephone, email, devise)
        VALUES ('ASC Cambérène', '', '', '', 'FCFA')"
    );
    $requete = $connexion->query(
        "SELECT * FROM parametres ORDER BY id_parametre ASC LIMIT 1"
    );
    $parametres = $requete->fetch(PDO::FETCH_ASSOC);
}
/* Enregistrement du formulaire */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nomAssociation = trim($_POST['nom_association'] ?? '');
    $adresse = trim($_POST['adresse'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $devise = trim($_POST['devise'] ?? 'FCFA');
    $logo = $parametres['logo'] ?? null;
    $ancienLogo = $logo;
    $devisesAutorisees = ['FCFA', 'EUR', 'USD'];
    if ($nomAssociation === '') {
        $message = "Le nom de l'association est obligatoire.";
        $typeMessage = 'erreur';
    } elseif (
        $email !== '' &&
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $message = "L'adresse e-mail n'est pas valide.";
        $typeMessage = 'erreur';
    } elseif (!in_array($devise, $devisesAutorisees, true)) {
        $message = "La devise sélectionnée n'est pas valide.";
        $typeMessage = 'erreur';
    } else {
        try {
            /* Vérification et enregistrement du logo */
            if (
                isset($_FILES['logo']) &&
                $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                if ($_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(
                        "Le téléversement du logo a échoué."
                    );
                }
                if ($_FILES['logo']['size'] > 2 * 1024 * 1024) {
                    throw new RuntimeException(
                        "Le logo ne doit pas dépasser 2 Mo."
                    );
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['logo']['tmp_name']);
                $extensionsAutorisees = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];
                if (!isset($extensionsAutorisees[$mime])) {
                    throw new RuntimeException(
                        "Choisis une image JPG, PNG ou WEBP."
                    );
                }
                $nomFichier = 'logo_' . bin2hex(random_bytes(8))
                    . '.' . $extensionsAutorisees[$mime];
                if (!move_uploaded_file(
                    $_FILES['logo']['tmp_name'],
                    $dossierLogos . $nomFichier
                )) {
                    throw new RuntimeException(
                        "Impossible d'enregistrer le logo."
                    );
                }
                $logo = 'uploads/logos/' . $nomFichier;
            }
            $sql = "UPDATE parametres
                    SET nom_association = ?,
                        adresse = ?,
                        telephone = ?,
                        email = ?,
                        logo = ?,
                        devise = ?
                    WHERE id_parametre = ?";
            $requete = $connexion->prepare($sql);
            $requete->execute([
                $nomAssociation,
                $adresse,
                $telephone,
                $email,
                $logo,
                $devise,
                $parametres['id_parametre']
            ]);
            /* Suppression de l'ancien logo après enregistrement */
            if (
                $logo !== $ancienLogo &&
                !empty($ancienLogo) &&
                strpos($ancienLogo, 'uploads/logos/') === 0
            ) {
                $ancienChemin = __DIR__ . '/' . $ancienLogo;
                if (is_file($ancienChemin)) {
                    unlink($ancienChemin);
                }
            }
            $message = "Les paramètres ont été enregistrés avec succès.";
            $typeMessage = 'succes';
            $requete = $connexion->query(
                "SELECT * FROM parametres
                 ORDER BY id_parametre ASC LIMIT 1"
            );
            $parametres = $requete->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $message = $e instanceof RuntimeException
                ? $e->getMessage()
                : "Une erreur est survenue lors de l'enregistrement.";
            $typeMessage = 'erreur';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paramètres - ASC Manager</title>
    <!-- CSS commun à toutes les pages -->
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>
<?php require_once __DIR__ . '/includes/menu.php'; ?>
<section class="bienvenue">
    <div>
        <h1>Paramètres de l'association</h1>
        <p>Configure les informations générales de ton ASC.</p>
    </div>
</section>
<?php if ($message !== ''): ?>
    <div class="message message-<?= htmlspecialchars($typeMessage) ?>">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>
<section class="carte">
    <h2>Informations générales</h2>
    <p>
        Configure ici les informations qui pourront être utilisées
        sur les documents et les reçus de l'association.
    </p>
    <form method="POST" enctype="multipart/form-data"
          class="formulaire">
        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="nom_association">
                    Nom de l'association *
                </label>
                <input
                    type="text"
                    id="nom_association"
                    name="nom_association"
                    value="<?= htmlspecialchars(
                        $parametres['nom_association'] ?? ''
                    ) ?>"
                    maxlength="150"
                    required
                >
            </div>
            <div class="groupe-formulaire">
                <label for="telephone">Téléphone</label>
                <input
                    type="tel"
                    id="telephone"
                    name="telephone"
                    value="<?= htmlspecialchars(
                        $parametres['telephone'] ?? ''
                    ) ?>"
                    maxlength="30"
                    placeholder="Ex. : 77 000 00 00"
                >
            </div>
            <div class="groupe-formulaire">
                <label for="email">Adresse e-mail</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= htmlspecialchars(
                        $parametres['email'] ?? ''
                    ) ?>"
                    maxlength="150"
                    placeholder="contact@association.sn"
                >
            </div>
            <div class="groupe-formulaire">
                <label for="devise">Devise</label>
                <select id="devise" name="devise" required>
                    <?php
                    $devises = [
                        'FCFA' => 'Franc CFA (FCFA)',
                        'EUR'  => 'Euro (EUR)',
                        'USD'  => 'Dollar américain (USD)'
                    ];
                    foreach ($devises as $code => $libelle):
                    ?>
                        <option
                            value="<?= htmlspecialchars($code) ?>"
                            <?= ($parametres['devise'] ?? 'FCFA') === $code
                                ? 'selected'
                                : '' ?>
                        >
                            <?= htmlspecialchars($libelle) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="groupe-formulaire">
                <label for="adresse">Adresse de l'association</label>
                <textarea
                    id="adresse"
                    name="adresse"
                    rows="3"
                    maxlength="255"
                    placeholder="Adresse de l'ASC Cambérène"
                ><?= htmlspecialchars($parametres['adresse'] ?? '') ?></textarea>
            </div>
            <div class="groupe-formulaire">
                <label for="logo">Logo de l'association</label>
                <input
                    type="file"
                    id="logo"
                    name="logo"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >
                <small>
                    Formats acceptés : JPG, PNG ou WEBP.
                    Taille maximale : 10 Mo.
                </small>
            </div>
        </div>
        <?php if (!empty($parametres['logo'])): ?>
            <div class="groupe-formulaire">
                <p><strong>Logo actuel</strong></p>
                <img
                    src="<?= htmlspecialchars($parametres['logo']) ?>"
                    alt="Logo de l'association"
                    style="max-width:180px; max-height:150px; object-fit:contain;"
                >
            </div>
        <?php endif; ?>
        <div style="margin-top:20px;">
            <button type="submit" class="bouton">
                Enregistrer les paramètres
            </button>
        </div>
    </form>
</section>
<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>