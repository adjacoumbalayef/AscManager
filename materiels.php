<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';

$categories = [
    'Sport',
    'Équipement',
    'Tenue',
    'Matériel médical',
    'Mobilier',
    'Sonorisation',
    'Autre'
];

$etats = [
    'Neuf',
    'Bon',
    'A reparer',
    'Hors service'
];

// Messages de confirmation
if (isset($_GET['message'])) {
    $messages = [
        'ajout' => 'Matériel ajouté avec succès.',
        'modification' => 'Matériel modifié avec succès.',
        'suppression' => 'Matériel supprimé avec succès.'
    ];

    if (isset($messages[$_GET['message']])) {
        $message = $messages[$_GET['message']];
        $typeMessage = 'succes';
    }
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id_materiel'] ?? 0);

    try {
        if (in_array($action, ['ajouter', 'modifier'], true)) {
            $nom = trim($_POST['nom'] ?? '');
            $categorie = trim($_POST['categorie'] ?? '');
            $quantite = filter_var($_POST['quantite'] ?? null, FILTER_VALIDATE_INT);
            $etat = $_POST['etat'] ?? '';
            $dateAcquisition = $_POST['date_acquisition'] ?? '';
            $valeur = str_replace(',', '.', trim($_POST['valeur_unitaire'] ?? ''));
            $notes = trim($_POST['notes'] ?? '');

            if ($nom === '') {
                throw new Exception('Le nom du matériel est obligatoire.');
            }

            if ($categorie === '') {
                throw new Exception('Veuillez choisir une catégorie.');
            }

            if ($quantite === false || $quantite === null || $quantite < 0) {
                throw new Exception('La quantité doit être un nombre entier positif ou nul.');
            }

            if (!in_array($etat, $etats, true)) {
                throw new Exception('Veuillez choisir un état valide.');
            }

            if (
                $dateAcquisition !== '' &&
                (
                    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateAcquisition) ||
                    !checkdate(
                        (int) substr($dateAcquisition, 5, 2),
                        (int) substr($dateAcquisition, 8, 2),
                        (int) substr($dateAcquisition, 0, 4)
                    )
                )
            ) {
                throw new Exception('La date d’acquisition est invalide.');
            }

            if ($valeur !== '' && (!is_numeric($valeur) || (float) $valeur < 0)) {
                throw new Exception('La valeur unitaire doit être positive ou nulle.');
            }

            if ($action === 'ajouter') {
                $sql = "INSERT INTO materiels
                        (nom, categorie, quantite, etat, date_acquisition,
                         valeur_unitaire, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";

                $stmt = $connexion->prepare($sql);
                $stmt->execute([
                    $nom,
                    $categorie,
                    $quantite,
                    $etat,
                    $dateAcquisition !== '' ? $dateAcquisition : null,
                    $valeur !== '' ? $valeur : null,
                    $notes !== '' ? $notes : null
                ]);

                header('Location: materiels.php?message=ajout');
                exit;
            }

            if ($id <= 0) {
                throw new Exception('Matériel introuvable.');
            }

            $sql = "UPDATE materiels
                    SET nom = ?, categorie = ?, quantite = ?, etat = ?,
                        date_acquisition = ?, valeur_unitaire = ?, notes = ?
                    WHERE id_materiel = ?";

            $stmt = $connexion->prepare($sql);
            $stmt->execute([
                $nom,
                $categorie,
                $quantite,
                $etat,
                $dateAcquisition !== '' ? $dateAcquisition : null,
                $valeur !== '' ? $valeur : null,
                $notes !== '' ? $notes : null,
                $id
            ]);

            header('Location: materiels.php?message=modification');
            exit;
        }

        if ($action === 'supprimer') {
            if ($id <= 0) {
                throw new Exception('Matériel introuvable.');
            }

            $stmt = $connexion->prepare(
                "DELETE FROM materiels WHERE id_materiel = ?"
            );
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Ce matériel est introuvable.');
            }

            header('Location: materiels.php?message=suppression');
            exit;
        }
    } catch (PDOException $e) {
        $message = 'Erreur de base de données. Vérifie la table materiels et ses colonnes.';
        $typeMessage = 'erreur';
    } catch (Exception $e) {
        $message = $e->getMessage();
        $typeMessage = 'erreur';
    }
}

// Recherche
$recherche = trim($_GET['recherche'] ?? '');
$filtreEtat = $_GET['etat'] ?? '';

if (!in_array($filtreEtat, $etats, true)) {
    $filtreEtat = '';
}

// Chargement du matériel à modifier
$materielAModifier = null;

if (isset($_GET['modifier'])) {
    $id = (int) $_GET['modifier'];

    if ($id > 0) {
        $stmt = $connexion->prepare(
            "SELECT * FROM materiels WHERE id_materiel = ?"
        );
        $stmt->execute([$id]);
        $materielAModifier = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$materielAModifier) {
            $message = 'Matériel introuvable.';
            $typeMessage = 'erreur';
        }
    }
}

// Statistiques
$stmt = $connexion->query(
    "SELECT
        COUNT(*) AS nombre_materiels,
        COALESCE(SUM(quantite), 0) AS quantite_totale,
        COALESCE(SUM(quantite * COALESCE(valeur_unitaire, 0)), 0) AS valeur_totale
     FROM materiels"
);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Historique du matériel
$sql = "SELECT * FROM materiels WHERE 1 = 1";
$params = [];

if ($recherche !== '') {
    $sql .= " AND (nom LIKE ? OR categorie LIKE ? OR notes LIKE ?)";
    $mot = '%' . $recherche . '%';
    $params = [$mot, $mot, $mot];
}

if ($filtreEtat !== '') {
    $sql .= " AND etat = ?";
    $params[] = $filtreEtat;
}

$sql .= " ORDER BY nom ASC";

$stmt = $connexion->prepare($sql);
$stmt->execute($params);
$materiels = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Valeurs du formulaire
$v = $materielAModifier ?: [];

$nomForm = $v['nom'] ?? '';
$categorieForm = $v['categorie'] ?? '';
$quantiteForm = $v['quantite'] ?? 0;
$etatForm = $v['etat'] ?? 'Bon';
$dateForm = $v['date_acquisition'] ?? '';
$valeurForm = $v['valeur_unitaire'] ?? '';
$notesForm = $v['notes'] ?? '';
$edition = $materielAModifier !== null;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion du matériel - ASC Manager</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="bienvenue">
    <h1>Gestion du matériel</h1>
    <p>Inventoriez les équipements et suivez leur état au sein de l’ASC Cambérène.</p>
</section>

<?php if ($message !== ''): ?>
    <div class="message message-<?php echo htmlspecialchars($typeMessage); ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<div class="grille-statistiques">
    <div class="statistique">
        <h3>Références de matériel</h3>
        <p><?php echo (int) $stats['nombre_materiels']; ?></p>
    </div>

    <div class="statistique">
        <h3>Quantité totale</h3>
        <p><?php echo (int) $stats['quantite_totale']; ?></p>
    </div>

    <div class="statistique">
        <h3>Valeur totale estimée</h3>
        <p><?php echo number_format((float) $stats['valeur_totale'], 0, ',', ' '); ?> FCFA</p>
    </div>
</div>

<section class="carte">
    <h2><?php echo $edition ? 'Modifier un matériel' : 'Ajouter un matériel'; ?></h2>

    <form action="materiels.php<?php echo $edition ? '?modifier=' . (int) $v['id_materiel'] : ''; ?>"
          method="POST" class="formulaire">

        <input type="hidden" name="action"
               value="<?php echo $edition ? 'modifier' : 'ajouter'; ?>">

        <?php if ($edition): ?>
            <input type="hidden" name="id_materiel"
                   value="<?php echo (int) $v['id_materiel']; ?>">
        <?php endif; ?>

        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="nom">Nom du matériel *</label>
                <input type="text" id="nom" name="nom"
                       value="<?php echo htmlspecialchars((string) $nomForm); ?>"
                       placeholder="Ex. : Ballons de football" required>
            </div>

            <div class="groupe-formulaire">
                <label for="categorie">Catégorie *</label>
                <select id="categorie" name="categorie" required>
                    <option value="">-- Choisir une catégorie --</option>
                    <?php foreach ($categories as $categorie): ?>
                        <option value="<?php echo htmlspecialchars($categorie); ?>"
                            <?php echo $categorieForm === $categorie ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($categorie); ?>
                        </option>
                    <?php endforeach; ?>

                    <?php if ($categorieForm !== '' && !in_array($categorieForm, $categories, true)): ?>
                        <option value="<?php echo htmlspecialchars($categorieForm); ?>" selected>
                            <?php echo htmlspecialchars($categorieForm); ?>
                        </option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="groupe-formulaire">
                <label for="quantite">Quantité *</label>
                <input type="number" id="quantite" name="quantite"
                       min="0" step="1"
                       value="<?php echo htmlspecialchars((string) $quantiteForm); ?>"
                       required>
            </div>

            <div class="groupe-formulaire">
                <label for="etat">État du matériel *</label>
                <select id="etat" name="etat" required>
                    <?php foreach ($etats as $etat): ?>
                        <option value="<?php echo htmlspecialchars($etat); ?>"
                            <?php echo $etatForm === $etat ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($etat === 'A reparer' ? 'À réparer' : $etat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="groupe-formulaire">
                <label for="date_acquisition">Date d’acquisition</label>
                <input type="date" id="date_acquisition" name="date_acquisition"
                       value="<?php echo htmlspecialchars((string) $dateForm); ?>">
            </div>

            <div class="groupe-formulaire">
                <label for="valeur_unitaire">Valeur unitaire (FCFA)</label>
                <input type="number" id="valeur_unitaire" name="valeur_unitaire"
                       min="0" step="1"
                       value="<?php echo htmlspecialchars((string) $valeurForm); ?>">
            </div>

            <div class="groupe-formulaire">
                <label for="notes">Observations</label>
                <textarea id="notes" name="notes" rows="3"
                          placeholder="État détaillé, emplacement, remarques..."><?php echo htmlspecialchars((string) $notesForm); ?></textarea>
            </div>
        </div>

        <button type="submit" class="bouton">
            <?php echo $edition ? 'Enregistrer les modifications' : 'Ajouter le matériel'; ?>
        </button>

        <?php if ($edition): ?>
            <a href="materiels.php" class="bouton bouton-secondaire">Annuler</a>
        <?php endif; ?>
    </form>
</section>

<section class="carte">
    <h2>Inventaire du matériel</h2>

    <form action="materiels.php" method="GET" class="filtres">
        <div class="groupe-formulaire">
            <label for="recherche">Rechercher</label>
            <input type="text" id="recherche" name="recherche"
                   value="<?php echo htmlspecialchars($recherche); ?>"
                   placeholder="Nom, catégorie ou observation">
        </div>

        <div class="groupe-formulaire">
            <label for="filtre_etat">Filtrer par état</label>
            <select id="filtre_etat" name="etat">
                <option value="">Tous les états</option>
                <?php foreach ($etats as $etat): ?>
                    <option value="<?php echo htmlspecialchars($etat); ?>"
                        <?php echo $filtreEtat === $etat ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($etat === 'A reparer' ? 'À réparer' : $etat); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="bouton">Rechercher</button>
        <a href="materiels.php" class="bouton bouton-secondaire">Réinitialiser</a>
    </form>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Matériel</th>
                    <th>Catégorie</th>
                    <th>Quantité</th>
                    <th>État</th>
                    <th>Date d’acquisition</th>
                    <th>Valeur totale</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($materiels): ?>
                    <?php foreach ($materiels as $materiel): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($materiel['nom']); ?></td>
                            <td><?php echo htmlspecialchars($materiel['categorie']); ?></td>
                            <td><?php echo (int) $materiel['quantite']; ?></td>
                            <td>
                                <?php echo htmlspecialchars($materiel['etat'] === 'A reparer' ? 'À réparer' : $materiel['etat']); ?>
                            </td>
                            <td>
                                <?php
                                echo !empty($materiel['date_acquisition'])
                                    ? date('d/m/Y', strtotime($materiel['date_acquisition']))
                                    : '—';
                                ?>
                            </td>
                            <td>
                                <?php
                                echo number_format(
                                    (float) $materiel['quantite'] * (float) ($materiel['valeur_unitaire'] ?? 0),
                                    0,
                                    ',',
                                    ' '
                                );
                                ?> FCFA
                            </td>
                            <td>
                                <a class="bouton bouton-secondaire"
                                   href="materiels.php?modifier=<?php echo (int) $materiel['id_materiel']; ?>">
                                    Modifier
                                </a>

                                <form action="materiels.php" method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Voulez-vous vraiment supprimer ce matériel ?');">
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="id_materiel"
                                           value="<?php echo (int) $materiel['id_materiel']; ?>">
                                    <button type="submit" class="bouton bouton-danger">
                                        Supprimer
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7">Aucun matériel trouvé.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>