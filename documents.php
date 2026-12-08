<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';

$typesDocuments = [
    'Statuts',
    'Reglement interieur',
    'Proces-verbal',
    'Contrat',
    'Facture',
    'Rapport',
    'Autorisation',
    'Autre'
];

$dossier = __DIR__ . '/uploads/documents/';

if (!is_dir($dossier)) {
    mkdir($dossier, 0755, true);
}

function h($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function dateCorrecte($date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

// TÉLÉCHARGEMENT INTÉGRÉ DANS CE FICHIER
if (isset($_GET['telecharger'])) {
    $id = (int) $_GET['telecharger'];

    $stmt = $connexion->prepare(
        "SELECT titre, fichier FROM documents WHERE id_document = ?"
    );
    $stmt->execute([$id]);
    $document = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$document || empty($document['fichier'])) {
        http_response_code(404);
        exit('Document introuvable.');
    }

    $nomFichier = basename($document['fichier']);
    $chemin = $dossier . $nomFichier;

    if (!is_file($chemin)) {
        http_response_code(404);
        exit('Le fichier est introuvable sur le serveur.');
    }

    $extension = strtolower(pathinfo($nomFichier, PATHINFO_EXTENSION));

    $typesMime = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png'
    ];

    if (!isset($typesMime[$extension])) {
        http_response_code(415);
        exit('Format de fichier non autorisé.');
    }

    $nomTelechargement = preg_replace(
        '/[^A-Za-z0-9._-]/',
        '_',
        $document['titre']
    );

    if ($nomTelechargement === '') {
        $nomTelechargement = 'document';
    }

    $nomTelechargement .= '.' . $extension;

    header('Content-Type: ' . $typesMime[$extension]);
    header('Content-Length: ' . filesize($chemin));
    header('Content-Disposition: attachment; filename="' . $nomTelechargement . '"');

    readfile($chemin);
    exit;
}

// MESSAGES
if (isset($_GET['message'])) {
    $messages = [
        'ajout' => 'Document ajouté avec succès.',
        'modification' => 'Document modifié avec succès.',
        'suppression' => 'Document supprimé avec succès.'
    ];

    if (isset($messages[$_GET['message']])) {
        $message = $messages[$_GET['message']];
        $typeMessage = 'succes';
    }
}

// AJOUTER, MODIFIER OU SUPPRIMER
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id_document'] ?? 0);

    try {
        if (in_array($action, ['ajouter', 'modifier'], true)) {
            $titre = trim($_POST['titre'] ?? '');
            $type = $_POST['type_document'] ?? '';
            $date = $_POST['date_document'] ?? '';
            $description = trim($_POST['description'] ?? '');

            if ($titre === '') {
                throw new Exception('Le titre est obligatoire.');
            }

            if (!in_array($type, $typesDocuments, true)) {
                throw new Exception('Choisis un type de document valide.');
            }

            if ($date !== '' && !dateCorrecte($date)) {
                throw new Exception('La date du document est invalide.');
            }

            $fichierEnvoye = isset($_FILES['fichier'])
                && $_FILES['fichier']['error'] !== UPLOAD_ERR_NO_FILE;

            $nomFichier = null;
            $ancienFichier = null;

            if ($action === 'modifier') {
                $stmt = $connexion->prepare(
                    "SELECT fichier FROM documents WHERE id_document = ?"
                );
                $stmt->execute([$id]);
                $ancien = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$ancien) {
                    throw new Exception('Document introuvable.');
                }

                $ancienFichier = $ancien['fichier'];
            }

            if ($action === 'ajouter' && !$fichierEnvoye) {
                throw new Exception('Sélectionne un fichier.');
            }

            if ($fichierEnvoye) {
                if ($_FILES['fichier']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Erreur lors de l’envoi du fichier.');
                }

                if ($_FILES['fichier']['size'] > 10 * 1024 * 1024) {
                    throw new Exception('Le fichier ne doit pas dépasser 10 Mo.');
                }

                $extension = strtolower(
                    pathinfo($_FILES['fichier']['name'], PATHINFO_EXTENSION)
                );

                $extensionsAutorisees = [
                    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'
                ];

                if (!in_array($extension, $extensionsAutorisees, true)) {
                    throw new Exception('Format refusé : PDF, Word, Excel, JPG ou PNG uniquement.');
                }

                $mimeAutorises = [
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'image/jpeg',
                    'image/png'
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['fichier']['tmp_name']);

                if (!in_array($mime, $mimeAutorises, true)) {
                    throw new Exception('Le contenu du fichier n’est pas un format autorisé.');
                }

                $nomFichier = bin2hex(random_bytes(16)) . '.' . $extension;

                if (!is_uploaded_file($_FILES['fichier']['tmp_name'])) {
                    throw new Exception('Fichier envoyé invalide.');
                }

                if (!move_uploaded_file(
                    $_FILES['fichier']['tmp_name'],
                    $dossier . $nomFichier
                )) {
                    throw new Exception('Impossible d’enregistrer le fichier.');
                }
            }

            if ($action === 'ajouter') {
                try {
                    $stmt = $connexion->prepare(
                        "INSERT INTO documents
                        (titre, type_document, fichier, date_document, description)
                        VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $titre,
                        $type,
                        $nomFichier,
                        $date !== '' ? $date : null,
                        $description !== '' ? $description : null
                    ]);
                } catch (Throwable $e) {
                    if ($nomFichier && is_file($dossier . $nomFichier)) {
                        unlink($dossier . $nomFichier);
                    }
                    throw $e;
                }

                header('Location: documents.php?message=ajout');
                exit;
            }

            $fichierFinal = $fichierEnvoye ? $nomFichier : $ancienFichier;

            try {
                $stmt = $connexion->prepare(
                    "UPDATE documents
                     SET titre = ?, type_document = ?, fichier = ?,
                         date_document = ?, description = ?
                     WHERE id_document = ?"
                );

                $stmt->execute([
                    $titre,
                    $type,
                    $fichierFinal,
                    $date !== '' ? $date : null,
                    $description !== '' ? $description : null,
                    $id
                ]);
            } catch (Throwable $e) {
                if ($fichierEnvoye && is_file($dossier . $nomFichier)) {
                    unlink($dossier . $nomFichier);
                }
                throw $e;
            }

            if ($fichierEnvoye && $ancienFichier) {
                $ancienChemin = $dossier . basename($ancienFichier);

                if (is_file($ancienChemin)) {
                    unlink($ancienChemin);
                }
            }

            header('Location: documents.php?message=modification');
            exit;
        }

        if ($action === 'supprimer') {
            $stmt = $connexion->prepare(
                "SELECT fichier FROM documents WHERE id_document = ?"
            );
            $stmt->execute([$id]);
            $document = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$document) {
                throw new Exception('Document introuvable.');
            }

            $stmt = $connexion->prepare(
                "DELETE FROM documents WHERE id_document = ?"
            );
            $stmt->execute([$id]);

            if (!empty($document['fichier'])) {
                $chemin = $dossier . basename($document['fichier']);

                if (is_file($chemin)) {
                    unlink($chemin);
                }
            }

            header('Location: documents.php?message=suppression');
            exit;
        }
    } catch (PDOException $e) {
        $message = 'Erreur de base de données. Vérifie la table documents.';
        $typeMessage = 'erreur';
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $typeMessage = 'erreur';
    }
}

// DOCUMENT À MODIFIER
$documentAModifier = null;

if (isset($_GET['modifier'])) {
    $stmt = $connexion->prepare(
        "SELECT * FROM documents WHERE id_document = ?"
    );
    $stmt->execute([(int) $_GET['modifier']]);
    $documentAModifier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$documentAModifier) {
        $message = 'Document introuvable.';
        $typeMessage = 'erreur';
    }
}

// RECHERCHE ET FILTRE
$recherche = trim($_GET['recherche'] ?? '');
$filtreType = $_GET['filtre_type'] ?? '';

if (!in_array($filtreType, $typesDocuments, true)) {
    $filtreType = '';
}

$sql = "SELECT * FROM documents WHERE 1=1";
$params = [];

if ($recherche !== '') {
    $sql .= " AND (titre LIKE ? OR description LIKE ?)";
    $mot = '%' . $recherche . '%';
    $params = [$mot, $mot];
}

if ($filtreType !== '') {
    $sql .= " AND type_document = ?";
    $params[] = $filtreType;
}

$sql .= " ORDER BY date_creation DESC, id_document DESC";

$stmt = $connexion->prepare($sql);
$stmt->execute($params);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$nombreDocuments = (int) $connexion->query(
    "SELECT COUNT(*) FROM documents"
)->fetchColumn();

$v = $documentAModifier ?: [];
$edition = $documentAModifier !== null;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents - ASC Manager</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="bienvenue">
    <h1>Gestion des documents</h1>
    <p>Centralisez les statuts, procès-verbaux, factures et rapports de l’ASC Cambérène.</p>
</section>

<?php if ($message !== ''): ?>
    <div class="message message-<?php echo h($typeMessage); ?>">
        <?php echo h($message); ?>
    </div>
<?php endif; ?>

<div class="grille-statistiques">
    <div class="statistique">
        <h3>Documents enregistrés</h3>
        <p><?php echo $nombreDocuments; ?></p>
    </div>
</div>

<section class="carte">
    <h2><?php echo $edition ? 'Modifier un document' : 'Ajouter un document'; ?></h2>

    <form action="documents.php<?php echo $edition ? '?modifier=' . (int) $v['id_document'] : ''; ?>"
          method="POST" enctype="multipart/form-data" class="formulaire">

        <input type="hidden" name="action"
               value="<?php echo $edition ? 'modifier' : 'ajouter'; ?>">

        <?php if ($edition): ?>
            <input type="hidden" name="id_document"
                   value="<?php echo (int) $v['id_document']; ?>">
        <?php endif; ?>

        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="titre">Titre *</label>
                <input type="text" id="titre" name="titre"
                       value="<?php echo h($v['titre'] ?? ''); ?>" required>
            </div>

            <div class="groupe-formulaire">
                <label for="type_document">Type *</label>
                <select id="type_document" name="type_document" required>
                    <option value="">-- Choisir --</option>
                    <?php foreach ($typesDocuments as $type): ?>
                        <option value="<?php echo h($type); ?>"
                            <?php echo ($v['type_document'] ?? '') === $type ? 'selected' : ''; ?>>
                            <?php echo h($type === 'Reglement interieur' ? 'Règlement intérieur' : $type); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="groupe-formulaire">
                <label for="date_document">Date du document</label>
                <input type="date" id="date_document" name="date_document"
                       value="<?php echo h($v['date_document'] ?? ''); ?>">
            </div>

            <div class="groupe-formulaire">
                <label for="fichier">
                    Fichier <?php echo $edition ? '(facultatif)' : '*'; ?>
                </label>
                <input type="file" id="fichier" name="fichier"
                       accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                       <?php echo $edition ? '' : 'required'; ?>>
                <small>PDF, Word, Excel, JPG ou PNG, maximum 10 Mo.</small>
            </div>

            <div class="groupe-formulaire">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="3"><?php echo h($v['description'] ?? ''); ?></textarea>
            </div>
        </div>

        <button type="submit" class="bouton">
            <?php echo $edition ? 'Enregistrer les modifications' : 'Ajouter le document'; ?>
        </button>

        <?php if ($edition): ?>
            <a href="documents.php" class="bouton bouton-secondaire">Annuler</a>
        <?php endif; ?>
    </form>
</section>

<section class="carte">
    <h2>Liste des documents</h2>

    <form action="documents.php" method="GET" class="filtres">
        <div class="groupe-formulaire">
            <label for="recherche">Rechercher</label>
            <input type="text" id="recherche" name="recherche"
                   value="<?php echo h($recherche); ?>"
                   placeholder="Titre ou description">
        </div>

        <div class="groupe-formulaire">
            <label for="filtre_type">Type de document</label>
            <select id="filtre_type" name="filtre_type">
                <option value="">Tous les types</option>
                <?php foreach ($typesDocuments as $type): ?>
                    <option value="<?php echo h($type); ?>"
                        <?php echo $filtreType === $type ? 'selected' : ''; ?>>
                        <?php echo h($type === 'Reglement interieur' ? 'Règlement intérieur' : $type); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="bouton">Rechercher</button>
        <a href="documents.php" class="bouton bouton-secondaire">Réinitialiser</a>
    </form>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Titre</th>
                    <th>Type</th>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Téléchargement</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($documents): ?>
                    <?php foreach ($documents as $document): ?>
                        <tr>
                            <td><?php echo h($document['titre']); ?></td>
                            <td><?php echo h($document['type_document']); ?></td>
                            <td>
                                <?php echo !empty($document['date_document'])
                                    ? date('d/m/Y', strtotime($document['date_document']))
                                    : '—'; ?>
                            </td>
                            <td><?php echo h($document['description'] ?? ''); ?></td>
                            <td>
                                <?php if (!empty($document['fichier'])): ?>
                                    <a href="documents.php?telecharger=<?php echo (int) $document['id_document']; ?>">
                                        Télécharger
                                    </a>
                                <?php else: ?>
                                    Aucun fichier
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="bouton bouton-secondaire"
                                   href="documents.php?modifier=<?php echo (int) $document['id_document']; ?>">
                                    Modifier
                                </a>

                                <form action="documents.php" method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Supprimer ce document et son fichier ?');">
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="id_document"
                                           value="<?php echo (int) $document['id_document']; ?>">
                                    <button type="submit" class="bouton bouton-danger">
                                        Supprimer
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">Aucun document trouvé.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>