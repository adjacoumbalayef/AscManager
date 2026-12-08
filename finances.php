<?php
require_once __DIR__ . '/config/connexion.php';

$message = '';
$typeMessage = '';
$edition = '';
$operation = null;

$categoriesRecettes = [
    'Don',
    'Subvention',
    'Evenement',
    'Partenariat',
    'Autre'
];

$modesPaiement = [
    'Especes' => 'Espèces',
    'Wave' => 'Wave',
    'Orange Money' => 'Orange Money',
    'Carte bancaire' => 'Carte bancaire',
    'Virement' => 'Virement'
];

function valeur($tableau, $cle, $defaut = '')
{
    return htmlspecialchars((string) ($tableau[$cle] ?? $defaut), ENT_QUOTES, 'UTF-8');
}

function dateValide($date)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

function rediriger($message)
{
    header('Location: finances.php?message=' . urlencode($message));
    exit;
}

// Messages après une opération
if (isset($_GET['message'])) {
    $messages = [
        'recette_ajoutee' => 'Recette ajoutée avec succès.',
        'recette_modifiee' => 'Recette modifiée avec succès.',
        'recette_supprimee' => 'Recette supprimée avec succès.',
        'depense_ajoutee' => 'Dépense ajoutée avec succès.',
        'depense_modifiee' => 'Dépense modifiée avec succès.',
        'depense_supprimee' => 'Dépense supprimée avec succès.'
    ];

    if (isset($messages[$_GET['message']])) {
        $message = $messages[$_GET['message']];
        $typeMessage = 'succes';
    }
}

// Traitement des formulaires
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        // AJOUTER OU MODIFIER UNE RECETTE
        if (in_array($action, ['ajouter_recette', 'modifier_recette'], true)) {
            $libelle = trim($_POST['libelle'] ?? '');
            $categorie = $_POST['categorie'] ?? '';
            $montant = str_replace(',', '.', trim($_POST['montant'] ?? ''));
            $date = $_POST['date_operation'] ?? '';
            $mode = $_POST['mode_paiement'] ?? '';
            $reference = trim($_POST['reference_paiement'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if ($libelle === '') {
                throw new Exception('Le libellé de la recette est obligatoire.');
            }

            if (!in_array($categorie, $categoriesRecettes, true)) {
                throw new Exception('Catégorie de recette invalide.');
            }

            if (!is_numeric($montant) || (float) $montant <= 0) {
                throw new Exception('Le montant doit être supérieur à zéro.');
            }

            if (!dateValide($date)) {
                throw new Exception('Veuillez choisir une date valide.');
            }

            if (!array_key_exists($mode, $modesPaiement)) {
                throw new Exception('Mode de paiement invalide.');
            }

            if ($action === 'ajouter_recette') {
                $sql = "INSERT INTO recettes
                        (libelle, categorie, montant, date_recette,
                         mode_paiement, reference_paiement, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";

                $stmt = $connexion->prepare($sql);
                $stmt->execute([
                    $libelle, $categorie, $montant, $date,
                    $mode, $reference ?: null, $notes ?: null
                ]);

                rediriger('recette_ajoutee');
            }

            if ($id <= 0) {
                throw new Exception('Recette introuvable.');
            }

            $stmt = $connexion->prepare(
                "UPDATE recettes
                 SET libelle = ?, categorie = ?, montant = ?,
                     date_recette = ?, mode_paiement = ?,
                     reference_paiement = ?, notes = ?
                 WHERE id_recette = ?"
            );

            $stmt->execute([
                $libelle, $categorie, $montant, $date,
                $mode, $reference ?: null, $notes ?: null, $id
            ]);

            rediriger('recette_modifiee');
        }

        // SUPPRIMER UNE RECETTE
        if ($action === 'supprimer_recette') {
            if ($id <= 0) {
                throw new Exception('Recette introuvable.');
            }

            $stmt = $connexion->prepare(
                "DELETE FROM recettes WHERE id_recette = ?"
            );
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Cette recette est introuvable.');
            }

            rediriger('recette_supprimee');
        }

        // AJOUTER OU MODIFIER UNE DEPENSE
        if (in_array($action, ['ajouter_depense', 'modifier_depense'], true)) {
            $libelle = trim($_POST['libelle'] ?? '');
            $categorie = trim($_POST['categorie'] ?? '');
            $montant = str_replace(',', '.', trim($_POST['montant'] ?? ''));
            $date = $_POST['date_operation'] ?? '';
            $mode = $_POST['mode_paiement'] ?? '';
            $beneficiaire = trim($_POST['beneficiaire'] ?? '');
            $justificatif = trim($_POST['justificatif'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if ($libelle === '') {
                throw new Exception('Le libellé de la dépense est obligatoire.');
            }

            if ($categorie === '') {
                throw new Exception('La catégorie de dépense est obligatoire.');
            }

            if (!is_numeric($montant) || (float) $montant <= 0) {
                throw new Exception('Le montant doit être supérieur à zéro.');
            }

            if (!dateValide($date)) {
                throw new Exception('Veuillez choisir une date valide.');
            }

            if (!array_key_exists($mode, $modesPaiement)) {
                throw new Exception('Mode de paiement invalide.');
            }

            if ($action === 'ajouter_depense') {
                $sql = "INSERT INTO depenses
                        (libelle, categorie, montant, date_depense,
                         mode_paiement, beneficiaire, justificatif, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

                $stmt = $connexion->prepare($sql);
                $stmt->execute([
                    $libelle, $categorie, $montant, $date, $mode,
                    $beneficiaire ?: null, $justificatif ?: null, $notes ?: null
                ]);

                rediriger('depense_ajoutee');
            }

            if ($id <= 0) {
                throw new Exception('Dépense introuvable.');
            }

            $sql = "UPDATE depenses
                    SET libelle = ?, categorie = ?, montant = ?,
                        date_depense = ?, mode_paiement = ?,
                        beneficiaire = ?, justificatif = ?, notes = ?
                    WHERE id_depense = ?";

            $stmt = $connexion->prepare($sql);
            $stmt->execute([
                $libelle, $categorie, $montant, $date, $mode,
                $beneficiaire ?: null, $justificatif ?: null,
                $notes ?: null, $id
            ]);

            rediriger('depense_modifiee');
        }

        // SUPPRIMER UNE DEPENSE
        if ($action === 'supprimer_depense') {
            if ($id <= 0) {
                throw new Exception('Dépense introuvable.');
            }

            $stmt = $connexion->prepare(
                "DELETE FROM depenses WHERE id_depense = ?"
            );
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Cette dépense est introuvable.');
            }

            rediriger('depense_supprimee');
        }

    } catch (Exception $e) {
        $message = $e instanceof PDOException
            ? 'Erreur de base de données. Vérifie les tables et les champs.'
            : $e->getMessage();

        $typeMessage = 'erreur';
    }
}

// Récupération d'une opération à modifier
if (isset($_GET['modifier'], $_GET['type'])) {
    $id = (int) $_GET['modifier'];
    $type = $_GET['type'];

    if ($id > 0 && in_array($type, ['recette', 'depense'], true)) {
        $table = $type === 'recette' ? 'recettes' : 'depenses';
        $champId = $type === 'recette' ? 'id_recette' : 'id_depense';

        $stmt = $connexion->prepare(
            "SELECT * FROM $table WHERE $champId = ?"
        );
        $stmt->execute([$id]);
        $operation = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($operation) {
            $edition = $type;
        } else {
            $message = 'Opération introuvable.';
            $typeMessage = 'erreur';
        }
    }
}

// Statistiques générales
$stmt = $connexion->query(
    "SELECT
        (SELECT COALESCE(SUM(montant), 0) FROM recettes) AS total_recettes,
        (SELECT COALESCE(SUM(montant), 0) FROM depenses) AS total_depenses,
        (SELECT COUNT(*) FROM recettes) AS nombre_recettes,
        (SELECT COUNT(*) FROM depenses) AS nombre_depenses"
);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalRecettes = (float) $stats['total_recettes'];
$totalDepenses = (float) $stats['total_depenses'];
$solde = $totalRecettes - $totalDepenses;

// Filtres des historiques
$recherche = trim($_GET['recherche'] ?? '');
$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';

if ($dateDebut !== '' && !dateValide($dateDebut)) {
    $dateDebut = '';
}

if ($dateFin !== '' && !dateValide($dateFin)) {
    $dateFin = '';
}

$recettes = [];
$depenses = [];

try {
    $sql = "SELECT * FROM recettes WHERE 1=1";
    $params = [];

    if ($recherche !== '') {
        $sql .= " AND (libelle LIKE ? OR categorie LIKE ? OR reference_paiement LIKE ?)";
        $mot = '%' . $recherche . '%';
        $params = [$mot, $mot, $mot];
    }

    if ($dateDebut !== '') {
        $sql .= " AND date_recette >= ?";
        $params[] = $dateDebut;
    }

    if ($dateFin !== '') {
        $sql .= " AND date_recette <= ?";
        $params[] = $dateFin;
    }

    $sql .= " ORDER BY date_recette DESC, id_recette DESC";

    $stmt = $connexion->prepare($sql);
    $stmt->execute($params);
    $recettes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sql = "SELECT * FROM depenses WHERE 1=1";
    $params = [];

    if ($recherche !== '') {
        $sql .= " AND (libelle LIKE ? OR categorie LIKE ? OR beneficiaire LIKE ?)";
        $mot = '%' . $recherche . '%';
        $params = [$mot, $mot, $mot];
    }

    if ($dateDebut !== '') {
        $sql .= " AND date_depense >= ?";
        $params[] = $dateDebut;
    }

    if ($dateFin !== '') {
        $sql .= " AND date_depense <= ?";
        $params[] = $dateFin;
    }

    $sql .= " ORDER BY date_depense DESC, id_depense DESC";

    $stmt = $connexion->prepare($sql);
    $stmt->execute($params);
    $depenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = 'Impossible de charger les historiques financiers.';
    $typeMessage = 'erreur';
}

// Valeurs du formulaire d'édition
$isRecette = $edition === 'recette';
$isDepense = $edition === 'depense';

$libelleForm = $operation['libelle'] ?? '';
$categorieForm = $operation['categorie'] ?? '';
$montantForm = $operation['montant'] ?? '';
$dateForm = $isRecette
    ? ($operation['date_recette'] ?? date('Y-m-d'))
    : ($operation['date_depense'] ?? date('Y-m-d'));
$modeForm = $operation['mode_paiement'] ?? 'Especes';
$referenceForm = $operation['reference_paiement'] ?? '';
$beneficiaireForm = $operation['beneficiaire'] ?? '';
$justificatifForm = $operation['justificatif'] ?? '';
$notesForm = $operation['notes'] ?? '';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recettes et dépenses - ASC Manager</title>
    <link rel="stylesheet" href="style.css?v=3">
</head>
<body>

<?php require_once __DIR__ . '/includes/menu.php'; ?>

<section class="bienvenue">
    <h1>Gestion financière</h1>
    <p>Suivez les recettes, les dépenses et le solde de l'ASC Cambérène.</p>
</section>

<?php if ($message !== ''): ?>
    <div class="message message-<?php echo valeur(['m' => $typeMessage], 'm'); ?>">
        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<div class="grille-statistiques">
    <div class="statistique">
        <h3>Total des recettes</h3>
        <p><?php echo number_format($totalRecettes, 0, ',', ' '); ?> FCFA</p>
    </div>

    <div class="statistique">
        <h3>Total des dépenses</h3>
        <p><?php echo number_format($totalDepenses, 0, ',', ' '); ?> FCFA</p>
    </div>

    <div class="statistique">
        <h3>Solde disponible</h3>
        <p><?php echo number_format($solde, 0, ',', ' '); ?> FCFA</p>
    </div>

    <div class="statistique">
        <h3>Nombre d'opérations</h3>
        <p><?php echo (int) $stats['nombre_recettes'] + (int) $stats['nombre_depenses']; ?></p>
    </div>
</div>

<section class="carte">
    <h2>
        <?php
        if ($isRecette) {
            echo 'Modifier une recette';
        } elseif ($isDepense) {
            echo 'Modifier une dépense';
        } else {
            echo 'Ajouter une opération financière';
        }
        ?>
    </h2>

    <form action="finances.php" method="POST" class="formulaire">
        <input type="hidden" name="action" id="action"
               value="<?php echo $isRecette ? 'modifier_recette' : ($isDepense ? 'modifier_depense' : 'ajouter_recette'); ?>">

        <input type="hidden" name="id"
               value="<?php echo (int) ($operation['id_recette'] ?? $operation['id_depense'] ?? 0); ?>">

        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="type_operation">Type d'opération *</label>
                <select id="type_operation" onchange="changerTypeOperation()" <?php echo ($edition !== '') ? 'disabled' : ''; ?>>
                    <option value="recette" <?php echo (!$isDepense) ? 'selected' : ''; ?>>Recette</option>
                    <option value="depense" <?php echo $isDepense ? 'selected' : ''; ?>>Dépense</option>
                </select>
            </div>

            <div class="groupe-formulaire">
                <label for="libelle">Libellé *</label>
                <input type="text" id="libelle" name="libelle"
                       value="<?php echo valeur(['v' => $libelleForm], 'v'); ?>"
                       placeholder="Ex. : Don d'un partenaire" required>
            </div>

            <div class="groupe-formulaire">
                <label for="categorie">Catégorie *</label>

                <select id="categorie" name="categorie" required>
                    <?php if ($isDepense): ?>
                        <option value="">-- Choisir une catégorie --</option>
                        <?php
                        $categoriesDepenses = [
                            'Transport', 'Équipement', 'Matériel',
                            'Restauration', 'Organisation', 'Autre'
                        ];
                        ?>
                        <?php foreach ($categoriesDepenses as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>"
                                <?php echo $categorieForm === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="">-- Choisir une catégorie --</option>
                        <?php foreach ($categoriesRecettes as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>"
                                <?php echo $categorieForm === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat === 'Evenement' ? 'Événement' : $cat); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="groupe-formulaire">
                <label for="montant">Montant en FCFA *</label>
                <input type="number" id="montant" name="montant"
                       min="1" step="1"
                       value="<?php echo valeur(['v' => $montantForm], 'v'); ?>"
                       required>
            </div>

            <div class="groupe-formulaire">
                <label for="date_operation">Date *</label>
                <input type="date" id="date_operation" name="date_operation"
                       value="<?php echo valeur(['v' => $dateForm], 'v'); ?>" required>
            </div>

            <div class="groupe-formulaire">
                <label for="mode_paiement">Mode de paiement *</label>
                <select id="mode_paiement" name="mode_paiement" required>
                    <?php foreach ($modesPaiement as $valeurMode => $nomMode): ?>
                        <option value="<?php echo htmlspecialchars($valeurMode); ?>"
                            <?php echo $modeForm === $valeurMode ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($nomMode); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="groupe-formulaire" id="champ_reference">
                <label for="reference_paiement">Référence du paiement</label>
                <input type="text" id="reference_paiement" name="reference_paiement"
                       value="<?php echo valeur(['v' => $referenceForm], 'v'); ?>"
                       placeholder="Référence de transaction">
            </div>

            <div class="groupe-formulaire" id="champ_beneficiaire">
                <label for="beneficiaire">Bénéficiaire de la dépense</label>
                <input type="text" id="beneficiaire" name="beneficiaire"
                       value="<?php echo valeur(['v' => $beneficiaireForm], 'v'); ?>"
                       placeholder="Nom du bénéficiaire"
                       <?php echo $isDepense ? '' : 'disabled'; ?>>
            </div>

            <div class="groupe-formulaire" id="champ_justificatif">
                <label for="justificatif">Justificatif (référence)</label>
                <input type="text" id="justificatif" name="justificatif"
                       value="<?php echo valeur(['v' => $justificatifForm], 'v'); ?>"
                       placeholder="Ex. : facture 001"
                       <?php echo $isDepense ? '' : 'disabled'; ?>>
            </div>

            <div class="groupe-formulaire">
                <label for="notes">Observations</label>
                <textarea id="notes" name="notes" rows="3"><?php echo valeur(['v' => $notesForm], 'v'); ?></textarea>
            </div>
        </div>

        <button type="submit" class="bouton" id="bouton_enregistrer">
            <?php echo ($edition !== '') ? 'Enregistrer les modifications' : 'Ajouter la recette'; ?>
        </button>

        <?php if ($edition !== ''): ?>
            <a href="finances.php" class="bouton bouton-secondaire">Annuler</a>
        <?php endif; ?>
    </form>
</section>

<section class="carte">
    <h2>Rechercher dans les opérations</h2>

    <form action="finances.php" method="GET" class="filtres">
        <div class="groupe-formulaire">
            <label for="recherche">Mot-clé</label>
            <input type="text" id="recherche" name="recherche"
                   value="<?php echo valeur(['v' => $recherche], 'v'); ?>"
                   placeholder="Libellé, catégorie, référence ou bénéficiaire">
        </div>

        <div class="groupe-formulaire">
            <label for="date_debut">Du</label>
            <input type="date" id="date_debut" name="date_debut"
                   value="<?php echo valeur(['v' => $dateDebut], 'v'); ?>">
        </div>

        <div class="groupe-formulaire">
            <label for="date_fin">Au</label>
            <input type="date" id="date_fin" name="date_fin"
                   value="<?php echo valeur(['v' => $dateFin], 'v'); ?>">
        </div>

        <button type="submit" class="bouton">Rechercher</button>
        <a href="finances.php" class="bouton bouton-secondaire">Réinitialiser</a>
    </form>
</section>

<section class="carte">
    <h2>Historique des recettes</h2>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Libellé</th>
                    <th>Catégorie</th>
                    <th>Montant</th>
                    <th>Paiement</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recettes): ?>
                    <?php foreach ($recettes as $r): ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($r['date_recette'])); ?></td>
                            <td><?php echo valeur($r, 'libelle'); ?></td>
                            <td><?php echo valeur($r, 'categorie'); ?></td>
                            <td><?php echo number_format((float) $r['montant'], 0, ',', ' '); ?> FCFA</td>
                            <td><?php echo valeur(['v' => $modesPaiement[$r['mode_paiement']] ?? $r['mode_paiement']], 'v'); ?></td>
                            <td>
                                <a class="bouton bouton-secondaire"
                                   href="finances.php?modifier=<?php echo (int) $r['id_recette']; ?>&type=recette">
                                    Modifier
                                </a>

                                <form action="finances.php" method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Supprimer cette recette ?');">
                                    <input type="hidden" name="action" value="supprimer_recette">
                                    <input type="hidden" name="id" value="<?php echo (int) $r['id_recette']; ?>">
                                    <button type="submit" class="bouton bouton-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="6">Aucune recette trouvée.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="carte">
    <h2>Historique des dépenses</h2>

    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Libellé</th>
                    <th>Catégorie</th>
                    <th>Montant</th>
                    <th>Bénéficiaire</th>
                    <th>Paiement</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($depenses): ?>
                    <?php foreach ($depenses as $d): ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($d['date_depense'])); ?></td>
                            <td><?php echo valeur($d, 'libelle'); ?></td>
                            <td><?php echo valeur($d, 'categorie'); ?></td>
                            <td><?php echo number_format((float) $d['montant'], 0, ',', ' '); ?> FCFA</td>
                            <td><?php echo valeur($d, 'beneficiaire', '—'); ?></td>
                            <td><?php echo valeur(['v' => $modesPaiement[$d['mode_paiement']] ?? $d['mode_paiement']], 'v'); ?></td>
                            <td>
                                <a class="bouton bouton-secondaire"
                                   href="finances.php?modifier=<?php echo (int) $d['id_depense']; ?>&type=depense">
                                    Modifier
                                </a>

                                <form action="finances.php" method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Supprimer cette dépense ?');">
                                    <input type="hidden" name="action" value="supprimer_depense">
                                    <input type="hidden" name="id" value="<?php echo (int) $d['id_depense']; ?>">
                                    <button type="submit" class="bouton bouton-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7">Aucune dépense trouvée.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
function changerTypeOperation() {
    const type = document.getElementById('type_operation').value;
    const edition = <?php echo json_encode($edition !== ''); ?>;

    if (edition) return;

    const action = document.getElementById('action');
    const bouton = document.getElementById('bouton_enregistrer');
    const beneficiaire = document.getElementById('beneficiaire');
    const justificatif = document.getElementById('justificatif');

    if (type === 'depense') {
        action.value = 'ajouter_depense';
        bouton.textContent = 'Ajouter la dépense';
        beneficiaire.disabled = false;
        justificatif.disabled = false;
    } else {
        action.value = 'ajouter_recette';
        bouton.textContent = 'Ajouter la recette';
        beneficiaire.disabled = true;
        justificatif.disabled = true;
    }
}
</script>

<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>

</body>
</html>