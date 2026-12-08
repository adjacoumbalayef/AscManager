<?php
require_once __DIR__ . '/config/connexion.php';
$messageErreur = '';
$recu = null;
$codeUrl = '';
$edition = null;
$rubriques = [
    'Inscription',
    'Cotisation',
    'École de foot',
    'Activité',
    'Don',
    'Subvention',
    'Partenariat',
    'Matériel',
    'Transport',
    'Équipement sportif',
    'Autre'
];
$modesPaiement = [
    'Especes',
    'Wave',
    'Orange Money',
    'Carte bancaire',
    'Virement'
];
function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}
/* =====================================================
   SUPPRIMER UN REÇU
===================================================== */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['supprimer_recu'])
) {
    $id = filter_var($_POST['id_recu'] ?? '', FILTER_VALIDATE_INT);
    if ($id && $id > 0) {
        $requete = $connexion->prepare(
            'DELETE FROM recus_asc WHERE id_recu = ?'
        );
        $requete->execute([$id]);
        header('Location: recus.php?supprime=1');
        exit;
    }
    $messageErreur = 'Le reçu sélectionné est invalide.';
}
/* =====================================================
   CRÉER OU MODIFIER UN REÇU
===================================================== */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && (
        isset($_POST['creer_recu'])
        || isset($_POST['modifier_recu'])
    )
) {
    $estModification = isset($_POST['modifier_recu']);
    $idRecu = filter_var($_POST['id_recu'] ?? '', FILTER_VALIDATE_INT);
    $type = $_POST['type_operation'] ?? '';
    $rubrique = $_POST['rubrique'] ?? '';
    $nom = trim($_POST['nom_personne'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $montant = filter_var(
        $_POST['montant'] ?? '',
        FILTER_VALIDATE_FLOAT
    );
    $mode = $_POST['mode_paiement'] ?? '';
    $dateSaisie = $_POST['date_operation'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    if (
        $estModification
        && (!$idRecu || $idRecu <= 0)
    ) {
        $messageErreur = 'Le reçu à modifier est invalide.';
    } elseif (!in_array($type, ['Recette', 'Depense'], true)) {
        $messageErreur = 'Choisis un type d’opération valide.';
    } elseif (!in_array($rubrique, $rubriques, true)) {
        $messageErreur = 'Choisis une rubrique valide.';
    } elseif ($nom === '' || $description === '') {
        $messageErreur = 'Le nom et la description sont obligatoires.';
    } elseif ($montant === false || $montant <= 0) {
        $messageErreur = 'Le montant doit être supérieur à zéro.';
    } elseif (!in_array($mode, $modesPaiement, true)) {
        $messageErreur = 'Choisis un mode de paiement valide.';
    } elseif ($dateSaisie === '') {
        $messageErreur = 'Indique la date de l’opération.';
    } else {
        $dateObjet = DateTime::createFromFormat(
            'Y-m-d\TH:i',
            $dateSaisie
        );
        if (
            !$dateObjet
            || $dateObjet->format('Y-m-d\TH:i') !== $dateSaisie
        ) {
            $messageErreur = 'La date de l’opération est invalide.';
        } else {
            try {
                $dateOperation = $dateObjet->format('Y-m-d H:i:s');
                if ($estModification) {
                    /* Vérifier que le reçu existe */
                    $requete = $connexion->prepare(
                        'SELECT id_recu FROM recus_asc WHERE id_recu = ?'
                    );
                    $requete->execute([$idRecu]);
                    if (!$requete->fetch(PDO::FETCH_ASSOC)) {
                        throw new RuntimeException(
                            'Le reçu sélectionné est introuvable.'
                        );
                    }
                    /*
                     * On ne modifie pas le statut du paiement.
                     * Modifier un reçu ne confirme pas un paiement.
                     */
                    $sql = "UPDATE recus_asc SET
                        type_operation = ?,
                        rubrique = ?,
                        nom_personne = ?,
                        telephone = ?,
                        description = ?,
                        montant = ?,
                        mode_paiement = ?,
                        date_operation = ?,
                        notes = ?
                        WHERE id_recu = ?";
                    $requete = $connexion->prepare($sql);
                    $requete->execute([
                        $type,
                        $rubrique,
                        $nom,
                        $telephone !== '' ? $telephone : null,
                        $description,
                        $montant,
                        $mode,
                        $dateOperation,
                        $notes !== '' ? $notes : null,
                        $idRecu
                    ]);
                    header(
                        'Location: recus.php?voir='
                        . $idRecu . '&modifie=1'
                    );
                    exit;
                } else {
                    /*
                     * Règle actuelle :
                     * espèces = payé ;
                     * autres modes = en attente.
                     */
                    $statut = ($mode === 'Especes')
                        ? 'Paye'
                        : 'En attente';
                    $codeVerification = bin2hex(random_bytes(32));
                    $numeroRecu = 'ASC-' . date('Ymd') . '-'
                        . strtoupper(bin2hex(random_bytes(4)));
                    $sql = "INSERT INTO recus_asc (
                        numero_recu,
                        type_operation,
                        rubrique,
                        nom_personne,
                        telephone,
                        description,
                        montant,
                        mode_paiement,
                        statut,
                        code_verification,
                        date_operation,
                        notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $requete = $connexion->prepare($sql);
                    $requete->execute([
                        $numeroRecu,
                        $type,
                        $rubrique,
                        $nom,
                        $telephone !== '' ? $telephone : null,
                        $description,
                        $montant,
                        $mode,
                        $statut,
                        $codeVerification,
                        $dateOperation,
                        $notes !== '' ? $notes : null
                    ]);
                    $idNouveauRecu = (int) $connexion->lastInsertId();
                    header(
                        'Location: recus.php?voir='
                        . $idNouveauRecu . '&succes=1'
                    );
                    exit;
                }
            } catch (Throwable $e) {
                $messageErreur = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Impossible d’enregistrer le reçu. Vérifie la base de données.';
            }
        }
    }
    /* Conserver les données en cas d'erreur de validation */
    if ($estModification && $idRecu && $idRecu > 0) {
        $requete = $connexion->prepare(
            'SELECT * FROM recus_asc WHERE id_recu = ?'
        );
        $requete->execute([$idRecu]);
        $edition = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
/* =====================================================
   CHARGER UN REÇU POUR MODIFICATION
===================================================== */
if (
    isset($_GET['modifier'])
    && ctype_digit((string) $_GET['modifier'])
) {
    $requete = $connexion->prepare(
        'SELECT * FROM recus_asc WHERE id_recu = ?'
    );
    $requete->execute([(int) $_GET['modifier']]);
    $edition = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$edition) {
        $messageErreur = 'Le reçu demandé est introuvable.';
    }
}
/* =====================================================
   CHARGER UN REÇU POUR AFFICHAGE ET IMPRESSION
===================================================== */
if (
    isset($_GET['voir'])
    && ctype_digit((string) $_GET['voir'])
) {
    $requete = $connexion->prepare(
        'SELECT * FROM recus_asc WHERE id_recu = ?'
    );
    $requete->execute([(int) $_GET['voir']]);
    $recu = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($recu) {
        $https = !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off';
        $protocole = $https ? 'https://' : 'http://';
        $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dossier = rtrim(
            str_replace(
                '\\',
                '/',
                dirname($_SERVER['SCRIPT_NAME'] ?? '/')
            ),
            '/'
        );
        $codeUrl = $protocole . $hote . $dossier
            . '/verifier_recu.php?code='
            . urlencode($recu['code_verification']);
    }
}
/* =====================================================
   HISTORIQUE
===================================================== */
$requete = $connexion->query(
    'SELECT id_recu, numero_recu, type_operation, rubrique,
            nom_personne, montant, mode_paiement, statut, date_operation
     FROM recus_asc
     ORDER BY id_recu DESC
     LIMIT 100'
);
$historique = $requete->fetchAll(PDO::FETCH_ASSOC);
/* Valeurs du formulaire */
$valeurs = $edition ?: [];
$typeForm = $valeurs['type_operation'] ?? '';
$rubriqueForm = $valeurs['rubrique'] ?? '';
$nomForm = $valeurs['nom_personne'] ?? '';
$telephoneForm = $valeurs['telephone'] ?? '';
$descriptionForm = $valeurs['description'] ?? '';
$montantForm = $valeurs['montant'] ?? '';
$modeForm = $valeurs['mode_paiement'] ?? '';
$dateForm = !empty($valeurs['date_operation'])
    ? date('Y-m-d\TH:i', strtotime($valeurs['date_operation']))
    : date('Y-m-d\TH:i');
$notesForm = $valeurs['notes'] ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reçus et paiements - ASC Manager</title>
    <link rel="stylesheet" href="style.css?v=3">
    <style>
        .zone-recu {
            background: #fff;
            border: 2px dashed #198754;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 25px;
        }
        .entete-recu {
            text-align: center;
            border-bottom: 1px solid #ddd;
            padding-bottom: 15px;
            margin-bottom: 18px;
        }
        .entete-recu h2 {
            color: #198754;
            margin-bottom: 6px;
        }
        .details-recu {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .detail-recu {
            padding: 10px;
            background: #f7f9f7;
            border-radius: 7px;
            overflow-wrap: anywhere;
        }
        .detail-recu strong {
            display: block;
            color: #555;
            font-size: 13px;
            margin-bottom: 5px;
        }
        .zone-qr {
            text-align: center;
            margin-top: 20px;
        }
        #qrcode {
            display: flex;
            justify-content: center;
            margin: 12px auto;
        }
        .actions-recu {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }
        .statut-attente {
            color: #8a5a00;
            font-weight: bold;
        }
        .statut-paye {
            color: #198754;
            font-weight: bold;
        }
        .bouton-action {
            display: inline-block;
            padding: 8px 12px;
            margin: 2px;
            border-radius: 6px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            font-size: 13px;
        }
        .bouton-modifier {
            background: #e8f0fe;
            color: #174ea6;
        }
        .bouton-supprimer {
            background: #fde8e7;
            color: #b42318;
        }
        .form-suppression {
            display: inline;
        }
        @media (max-width: 650px) {
            .details-recu {
                grid-template-columns: 1fr;
            }
        }
        @media print {
            body * {
                visibility: hidden;
            }
            #zone-impression,
            #zone-impression * {
                visibility: visible;
            }
            #zone-impression {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                border: none;
            }
            .actions-recu,
            .ne-pas-imprimer {
                display: none !important;
            }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/menu.php'; ?>
<section class="bienvenue">
    <div>
        <h1>Reçus et paiements</h1>
        <p>Gestion des recettes, dépenses et reçus de l'association.</p>
    </div>
</section>
<?php if (isset($_GET['succes'])): ?>
    <div class="message message-succes">
        Le reçu a été créé avec succès.
    </div>
<?php endif; ?>
<?php if (isset($_GET['modifie'])): ?>
    <div class="message message-succes">
        Le reçu a été modifié avec succès.
    </div>
<?php endif; ?>
<?php if (isset($_GET['supprime'])): ?>
    <div class="message message-succes">
        Le reçu a été supprimé.
    </div>
<?php endif; ?>
<?php if ($messageErreur !== ''): ?>
    <div class="message message-erreur">
        <?= e($messageErreur) ?>
    </div>
<?php endif; ?>
<?php if ($recu): ?>
    <section class="zone-recu" id="zone-impression">
        <div class="entete-recu">
            <h2>ASC MANAGER CAMBÉRÈNE</h2>
            <p>
                <?= $recu['type_operation'] === 'Recette'
                    ? 'REÇU D’ENCAISSEMENT'
                    : 'JUSTIFICATIF DE DÉPENSE' ?>
            </p>
            <strong><?= e($recu['numero_recu']) ?></strong>
        </div>
        <div class="details-recu">
            <div class="detail-recu">
                <strong>Type d’opération</strong>
                <?= e($recu['type_operation']) ?>
            </div>
            <div class="detail-recu">
                <strong>Rubrique</strong>
                <?= e($recu['rubrique']) ?>
            </div>
            <div class="detail-recu">
                <strong>Nom</strong>
                <?= e($recu['nom_personne']) ?>
            </div>
            <div class="detail-recu">
                <strong>Description</strong>
                <?= e($recu['description']) ?>
            </div>
            <div class="detail-recu">
                <strong>Montant</strong>
                <?= number_format((float) $recu['montant'], 0, ',', ' ') ?> FCFA
            </div>
            <div class="detail-recu">
                <strong>Mode de paiement</strong>
                <?= e($recu['mode_paiement']) ?>
            </div>
            <div class="detail-recu">
                <strong>Date de l’opération</strong>
                <?= e(date('d/m/Y à H:i', strtotime($recu['date_operation']))) ?>
            </div>
            <div class="detail-recu">
                <strong>Statut</strong>
                <span class="<?= $recu['statut'] === 'Paye'
                    ? 'statut-paye' : 'statut-attente' ?>">
                    <?= $recu['statut'] === 'Paye'
                        ? 'Payé / confirmé'
                        : 'En attente de vérification' ?>
                </span>
            </div>
        </div>
        <div class="zone-qr">
            <strong>QR code de vérification</strong>
            <div id="qrcode"></div>
            <small>Scanne ce code pour vérifier le statut du reçu.</small>
        </div>
        <div class="actions-recu ne-pas-imprimer">
            <button class="bouton bouton-jaune" type="button"
                    onclick="window.print()">
                Imprimer le reçu
            </button>
            <a class="bouton bouton-secondaire" href="recus.php">
                Retour à l'historique
            </a>
        </div>
    </section>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const lienVerification = <?= json_encode(
            $codeUrl,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        ) ?>;
        if (typeof QRCode !== 'undefined') {
            new QRCode(document.getElementById('qrcode'), {
                text: lienVerification,
                width: 150,
                height: 150
            });
        } else {
            document.getElementById('qrcode').textContent =
                'QR code indisponible : vérifie ta connexion Internet.';
        }
    </script>
<?php endif; ?>
<section class="carte">
    <h2>
        <?= $edition ? 'Modifier le reçu' : 'Enregistrer une opération' ?>
    </h2>
    <p>
        Le numéro du reçu est généré automatiquement.
        Aucune référence de paiement n'est à saisir dans ce formulaire.
    </p>
    <form method="POST" action="recus.php" class="formulaire">
        <?php if ($edition): ?>
            <input type="hidden" name="id_recu"
                   value="<?= (int) $edition['id_recu'] ?>">
        <?php endif; ?>
        <div class="grille-formulaire">
            <div class="groupe-formulaire">
                <label for="type_operation">Type d’opération *</label>
                <select id="type_operation" name="type_operation" required>
                    <option value="">Choisir...</option>
                    <option value="Recette"
                        <?= $typeForm === 'Recette' ? 'selected' : '' ?>>
                        Recette — argent reçu par l’ASC
                    </option>
                    <option value="Depense"
                        <?= $typeForm === 'Depense' ? 'selected' : '' ?>>
                        Dépense — argent payé par l’ASC
                    </option>
                </select>
            </div>
            <div class="groupe-formulaire">
                <label for="rubrique">Rubrique *</label>
                <select id="rubrique" name="rubrique" required>
                    <option value="">Choisir une rubrique...</option>
                    <?php foreach ($rubriques as $rubrique): ?>
                        <option value="<?= e($rubrique) ?>"
                            <?= $rubriqueForm === $rubrique ? 'selected' : '' ?>>
                            <?= e($rubrique) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="groupe-formulaire">
                <label for="nom_personne">Nom de la personne ou du bénéficiaire *</label>
                <input type="text" id="nom_personne" name="nom_personne"
                       maxlength="150" value="<?= e($nomForm) ?>" required>
            </div>
            <div class="groupe-formulaire">
                <label for="telephone">Téléphone</label>
                <input type="tel" id="telephone" name="telephone"
                       maxlength="30" value="<?= e($telephoneForm) ?>">
            </div>
            <div class="groupe-formulaire">
                <label for="description">Description de l’opération *</label>
                <input type="text" id="description" name="description"
                       maxlength="255" value="<?= e($descriptionForm) ?>" required>
            </div>
            <div class="groupe-formulaire">
                <label for="montant">Montant en FCFA *</label>
                <input type="number" id="montant" name="montant"
                       min="1" step="1" value="<?= e($montantForm) ?>" required>
            </div>
            <div class="groupe-formulaire">
                <label for="mode_paiement">Mode de paiement *</label>
                <select id="mode_paiement" name="mode_paiement" required>
                    <option value="">Choisir...</option>
                    <?php foreach ($modesPaiement as $mode): ?>
                        <option value="<?= e($mode) ?>"
                            <?= $modeForm === $mode ? 'selected' : '' ?>>
                            <?= $mode === 'Especes' ? 'Espèces' : e($mode) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="groupe-formulaire">
                <label for="date_operation">Date de l’opération *</label>
                <input type="datetime-local" id="date_operation"
                       name="date_operation"
                       value="<?= e($dateForm) ?>" required>
            </div>
            <div class="groupe-formulaire">
                <label for="notes">Notes complémentaires</label>
                <textarea id="notes" name="notes"
                          rows="3"><?= e($notesForm) ?></textarea>
            </div>
        </div>
        <div class="actions-recu" style="margin-top:20px;">
            <button type="submit"
                    name="<?= $edition ? 'modifier_recu' : 'creer_recu' ?>"
                    class="bouton bouton-jaune">
                <?= $edition
                    ? 'Enregistrer les modifications'
                    : 'Enregistrer et générer le reçu' ?>
            </button>
            <?php if ($edition): ?>
                <a href="recus.php" class="bouton bouton-secondaire">
                    Annuler
                </a>
            <?php endif; ?>
        </div>
    </form>
</section>
<section class="carte">
    <h2>Historique des opérations</h2>
    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>N° reçu</th>
                    <th>Type</th>
                    <th>Rubrique</th>
                    <th>Personne</th>
                    <th>Montant</th>
                    <th>Mode</th>
                    <th>Statut</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($historique)): ?>
                <tr>
                    <td colspan="9">
                        Aucune opération enregistrée pour le moment.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($historique as $ligne): ?>
                    <tr>
                        <td><?= e($ligne['numero_recu']) ?></td>
                        <td><?= e($ligne['type_operation']) ?></td>
                        <td><?= e($ligne['rubrique']) ?></td>
                        <td><?= e($ligne['nom_personne']) ?></td>
                        <td>
                            <?= number_format(
                                (float) $ligne['montant'],
                                0,
                                ',',
                                ' '
                            ) ?> FCFA
                        </td>
                        <td><?= e($ligne['mode_paiement']) ?></td>
                        <td>
                            <span class="<?= $ligne['statut'] === 'Paye'
                                ? 'statut-paye' : 'statut-attente' ?>">
                                <?= $ligne['statut'] === 'Paye'
                                    ? 'Payé' : 'En attente' ?>
                            </span>
                        </td>
                        <td>
                            <?= e(date(
                                'd/m/Y H:i',
                                strtotime($ligne['date_operation'])
                            )) ?>
                        </td>
                        <td>
                            <div class="actions-recu">
                                <a class="bouton-action bouton-modifier"
                                   href="recus.php?modifier=<?= (int) $ligne['id_recu'] ?>">
                                    Modifier
                                </a>
                                <a class="bouton-action bouton-secondaire"
                                   href="recus.php?voir=<?= (int) $ligne['id_recu'] ?>">
                                    Voir / imprimer
                                </a>
                                <form method="POST" action="recus.php"
                                      class="form-suppression"
                                      onsubmit="return confirm('Veux-tu vraiment supprimer ce reçu ? Cette action est définitive.');">
                                    <input type="hidden" name="id_recu"
                                           value="<?= (int) $ligne['id_recu'] ?>">
                                    <button type="submit"
                                            name="supprimer_recu"
                                            class="bouton-action bouton-supprimer">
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
</section>
<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>