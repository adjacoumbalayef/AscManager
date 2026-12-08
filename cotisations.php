<?php
require_once __DIR__ . '/config/connexion.php';
$message = '';
$typeMessage = '';
$recherche = trim($_GET['recherche'] ?? '');
$modesPaiement = [
    'Especes',
    'Wave',
    'Orange Money',
    'Carte bancaire',
    'Virement'
];
$libellesDisponibles = [
    'Cotisation mensuelle',
    'Cotisation annuelle',
    'Cotisation exceptionnelle',
    'Participation aux activités',
    'Cotisation sportive',
    'Cotisation école de football',
    'Autre'
];
$notesDisponibles = [
    'Paiement complet',
    'Paiement partiel',
    'Paiement en avance',
    'Régularisation des arriérés',
    'Autre'
];
$moisDisponibles = [
    'Janvier', 'Février', 'Mars', 'Avril',
    'Mai', 'Juin', 'Juillet', 'Août',
    'Septembre', 'Octobre', 'Novembre', 'Décembre'
];
$anneeActuelle = (int) date('Y');
$periodesDisponibles = [];
for ($annee = $anneeActuelle - 2; $annee <= $anneeActuelle + 2; $annee++) {
    foreach ($moisDisponibles as $mois) {
        $periodesDisponibles[] = $mois . ' ' . $annee;
    }
}
function afficherFCFA($montant) {
    return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
}
function e($valeur) {
    return htmlspecialchars((string) ($valeur ?? ''), ENT_QUOTES, 'UTF-8');
}
/* ========================================
   TRAITEMENT DES FORMULAIRES
======================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    /* ---------- SUPPRIMER UNE COTISATION ---------- */
    if ($action === 'supprimer') {
        $id = filter_var(
            $_POST['id_cotisation'] ?? '',
            FILTER_VALIDATE_INT
        );
        if (!$id || $id < 1) {
            $message = 'Identifiant de cotisation invalide.';
            $typeMessage = 'erreur';
        } else {
            try {
                $verification = $connexion->prepare(
                    "SELECT id_cotisation
                     FROM cotisations
                     WHERE id_cotisation = ?"
                );
                $verification->execute([$id]);
                if (!$verification->fetch()) {
                    $message = 'Cette cotisation est introuvable.';
                    $typeMessage = 'erreur';
                } else {
                    $suppression = $connexion->prepare(
                        "DELETE FROM cotisations
                         WHERE id_cotisation = ?"
                    );
                    $suppression->execute([$id]);
                    header('Location: cotisations.php?succes=suppression');
                    exit;
                }
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $message = 'Impossible de supprimer cette cotisation.';
                $typeMessage = 'erreur';
            }
        }
    }
    /* ---------- AJOUTER OU MODIFIER ---------- */
    if ($action === 'ajouter' || $action === 'modifier') {
        $idCotisation = filter_var(
            $_POST['id_cotisation'] ?? '',
            FILTER_VALIDATE_INT
        );
        $idMembre = filter_var(
            $_POST['id_membre'] ?? '',
            FILTER_VALIDATE_INT
        );
        $libelleChoisi = trim($_POST['libelle'] ?? '');
        $libelle = $libelleChoisi;
        $periode = trim($_POST['periode'] ?? '');
        $montantSaisi = $_POST['montant'] ?? '';
        $datePaiement = $_POST['date_paiement'] ?? '';
        $modePaiement = $_POST['mode_paiement'] ?? '';
        $notesChoisies = trim($_POST['notes'] ?? '');
        $notes = $notesChoisies;
        $autreLibelle = trim($_POST['autre_libelle'] ?? '');
        $autresNotes = trim($_POST['autres_notes'] ?? '');
        if ($libelleChoisi === 'Autre') {
            $libelle = $autreLibelle;
        }
        if ($notesChoisies === 'Autre') {
            $notes = $autresNotes;
        }
        $dateValide =
            is_string($datePaiement)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePaiement)
            && checkdate(
                (int) substr($datePaiement, 5, 2),
                (int) substr($datePaiement, 8, 2),
                (int) substr($datePaiement, 0, 4)
            );
        $montantValide =
            is_numeric($montantSaisi)
            && (float) $montantSaisi > 0;
        $idValide = $action !== 'modifier'
            || ($idCotisation && $idCotisation > 0);
        if (!$idValide) {
            $message = 'Identifiant de cotisation invalide.';
            $typeMessage = 'erreur';
        } elseif (!$idMembre || $libelle === '') {
            $message = 'Sélectionne un membre et renseigne le libellé.';
            $typeMessage = 'erreur';
        } elseif (!in_array($libelleChoisi, $libellesDisponibles, true)) {
            $message = 'Le libellé sélectionné est invalide.';
            $typeMessage = 'erreur';
        } elseif (
            $libelleChoisi === 'Autre'
            && $autreLibelle === ''
        ) {
            $message = 'Précise le libellé choisi dans Autre.';
            $typeMessage = 'erreur';
        } elseif (!in_array($notesChoisies, $notesDisponibles, true)
            && $notesChoisies !== '') {
            $message = 'Le choix des notes est invalide.';
            $typeMessage = 'erreur';
        } elseif (
            $notesChoisies === 'Autre'
            && $autresNotes === ''
        ) {
            $message = 'Précise les notes dans Autre.';
            $typeMessage = 'erreur';
        } elseif ($periode !== '' && !in_array(
            $periode,
            $periodesDisponibles,
            true
        )) {
            $message = 'La période sélectionnée est invalide.';
            $typeMessage = 'erreur';
        } elseif (!$montantValide) {
            $message = 'Le montant doit être supérieur à zéro.';
            $typeMessage = 'erreur';
        } elseif (!$dateValide) {
            $message = 'La date de paiement est invalide.';
            $typeMessage = 'erreur';
        } elseif (!in_array($modePaiement, $modesPaiement, true)) {
            $message = 'Le mode de paiement est invalide.';
            $typeMessage = 'erreur';
        } else {
            try {
                $connexion->beginTransaction();
                if ($action === 'modifier') {
                    $verifCotisation = $connexion->prepare(
                        "SELECT id_cotisation
                         FROM cotisations
                         WHERE id_cotisation = ?
                         FOR UPDATE"
                    );
                    $verifCotisation->execute([$idCotisation]);
                    if (!$verifCotisation->fetch()) {
                        throw new RuntimeException(
                            'La cotisation à modifier est introuvable.'
                        );
                    }
                }
                $verifMembre = $connexion->prepare(
                    "SELECT id_membre
                     FROM membres
                     WHERE id_membre = ?
                       AND (
                           statut = 'Actif'
                           OR id_membre = (
                               SELECT id_membre
                               FROM cotisations
                               WHERE id_cotisation = ?
                           )
                       )
                     FOR UPDATE"
                );
                $verifMembre->execute([
                    $idMembre,
                    $action === 'modifier' ? $idCotisation : 0
                ]);
                if (!$verifMembre->fetch()) {
                    throw new RuntimeException(
                        'Le membre sélectionné est introuvable ou inactif.'
                    );
                }
                if ($action === 'ajouter') {
                    $requete = $connexion->prepare(
                        "INSERT INTO cotisations (
                            id_membre,
                            libelle,
                            periode,
                            montant,
                            date_paiement,
                            mode_paiement,
                            reference_paiement,
                            notes
                        ) VALUES (?, ?, ?, ?, ?, ?, NULL, ?)"
                    );
                    $requete->execute([
                        $idMembre,
                        $libelle,
                        $periode !== '' ? $periode : null,
                        (float) $montantSaisi,
                        $datePaiement,
                        $modePaiement,
                        $notes !== '' ? $notes : null
                    ]);
                    $nouvelId = (int) $connexion->lastInsertId();
                    $connexion->commit();
                    header(
                        'Location: cotisations.php?succes=ajout&id='
                        . $nouvelId
                    );
                    exit;
                } else {
                    $requete = $connexion->prepare(
                        "UPDATE cotisations
                         SET id_membre = ?,
                             libelle = ?,
                             periode = ?,
                             montant = ?,
                             date_paiement = ?,
                             mode_paiement = ?,
                             notes = ?
                         WHERE id_cotisation = ?"
                    );
                    $requete->execute([
                        $idMembre,
                        $libelle,
                        $periode !== '' ? $periode : null,
                        (float) $montantSaisi,
                        $datePaiement,
                        $modePaiement,
                        $notes !== '' ? $notes : null,
                        $idCotisation
                    ]);
                    $connexion->commit();
                    header(
                        'Location: cotisations.php?succes=modification&id='
                        . $idCotisation
                    );
                    exit;
                }
            } catch (Throwable $e) {
                if ($connexion->inTransaction()) {
                    $connexion->rollBack();
                }
                error_log($e->getMessage());
                $message = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Une erreur est survenue pendant l’enregistrement.';
                $typeMessage = 'erreur';
            }
        }
    }
}
/* ========================================
   MESSAGES DE CONFIRMATION
======================================== */
if (($_GET['succes'] ?? '') === 'ajout') {
    $message = 'La cotisation a été enregistrée avec succès.';
    $typeMessage = 'succes';
} elseif (($_GET['succes'] ?? '') === 'modification') {
    $message = 'La cotisation a été modifiée avec succès.';
    $typeMessage = 'succes';
} elseif (($_GET['succes'] ?? '') === 'suppression') {
    $message = 'La cotisation a été supprimée.';
    $typeMessage = 'succes';
}
/* ========================================
   REÇU IMPRIMABLE
======================================== */
if (isset($_GET['recu'])) {
    $idRecu = filter_var($_GET['recu'], FILTER_VALIDATE_INT);
    if (!$idRecu || $idRecu < 1) {
        http_response_code(400);
        exit('Numéro de reçu invalide.');
    }
    $requeteRecu = $connexion->prepare(
        "SELECT c.*, m.nom, m.prenom, m.numero_membre
         FROM cotisations c
         INNER JOIN membres m ON m.id_membre = c.id_membre
         WHERE c.id_cotisation = ?"
    );
    $requeteRecu->execute([$idRecu]);
    $recu = $requeteRecu->fetch();
    if (!$recu) {
        http_response_code(404);
        exit('Reçu introuvable.');
    }
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Reçu de cotisation - ASC Cambérène</title>
        <link rel="stylesheet" href="style.css?v=4">
        <style>
            .recu {
                max-width: 700px;
                margin: 35px auto;
                padding: 35px;
                background: #fff;
                border: 2px solid #166534;
                border-radius: 12px;
            }
            .recu-entete {
                text-align: center;
                border-bottom: 2px solid #facc15;
                padding-bottom: 18px;
                margin-bottom: 25px;
            }
            .recu-ligne {
                display: flex;
                justify-content: space-between;
                gap: 15px;
                padding: 12px 0;
                border-bottom: 1px solid #e5e7eb;
            }
            .recu-total {
                margin-top: 20px;
                padding: 18px;
                background: #dcfce7;
                color: #166534;
                font-size: 22px;
                font-weight: bold;
                text-align: center;
                border-radius: 8px;
            }
            .recu-actions {
                text-align: center;
                margin: 20px;
            }
            @media print {
                body { background: #fff; }
                .recu { margin: 0 auto; box-shadow: none; }
                .recu-actions { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="recu">
            <div class="recu-entete">
                <h1>ASC Cambérène</h1>
                <p>Reçu de cotisation</p>
                <strong>Reçu N° <?= (int) $recu['id_cotisation'] ?></strong>
            </div>
            <div class="recu-ligne">
                <strong>Membre</strong>
                <span><?= e($recu['prenom'] . ' ' . $recu['nom']) ?></span>
            </div>
            <div class="recu-ligne">
                <strong>Numéro du membre</strong>
                <span><?= e($recu['numero_membre']) ?></span>
            </div>
            <div class="recu-ligne">
                <strong>Libellé</strong>
                <span><?= e($recu['libelle']) ?></span>
            </div>
            <div class="recu-ligne">
                <strong>Période</strong>
                <span><?= e($recu['periode']) ?></span>
            </div>
            <div class="recu-ligne">
                <strong>Date du paiement</strong>
                <span><?= date('d/m/Y', strtotime($recu['date_paiement'])) ?></span>
            </div>
            <div class="recu-ligne">
                <strong>Mode de paiement</strong>
                <span><?= e($recu['mode_paiement']) ?></span>
            </div>
            <?php if (!empty($recu['notes'])): ?>
                <div class="recu-ligne">
                    <strong>Notes</strong>
                    <span><?= e($recu['notes']) ?></span>
                </div>
            <?php endif; ?>
            <div class="recu-total">
                Montant reçu : <?= afficherFCFA($recu['montant']) ?>
            </div>
            <p style="margin-top:30px;">
                Signature du trésorier : __________________
            </p>
        </div>
        <div class="recu-actions">
            <button class="bouton" onclick="window.print()">Imprimer le reçu</button>
            <a class="bouton-secondaire" href="cotisations.php">Retour</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}
/* ========================================
   MEMBRES DISPONIBLES
======================================== */
$membresActifs = $connexion->query(
    "SELECT id_membre, numero_membre, nom, prenom
     FROM membres
     WHERE statut = 'Actif'
     ORDER BY nom, prenom"
)->fetchAll();
/* ========================================
   CHARGER UNE COTISATION À MODIFIER
======================================== */
$cotisationAModifier = null;
$idModification = filter_var(
    $_GET['modifier'] ?? '',
    FILTER_VALIDATE_INT
);
if ($idModification && $idModification > 0) {
    $requeteModification = $connexion->prepare(
        "SELECT *
         FROM cotisations
         WHERE id_cotisation = ?"
    );
    $requeteModification->execute([$idModification]);
    $cotisationAModifier = $requeteModification->fetch();
    if (!$cotisationAModifier) {
        $message = 'La cotisation à modifier est introuvable.';
        $typeMessage = 'erreur';
    } else {
        /*
         * Si le membre de cette cotisation est devenu inactif,
         * on l'ajoute temporairement à la liste pour permettre
         * de modifier ses informations sans changer de membre.
         */
        $membreDeLaCotisation = $connexion->prepare(
            "SELECT id_membre, numero_membre, nom, prenom
             FROM membres
             WHERE id_membre = ?"
        );
        $membreDeLaCotisation->execute([
            $cotisationAModifier['id_membre']
        ]);
        $membreExistant = $membreDeLaCotisation->fetch();
        if ($membreExistant) {
            $idsMembres = array_column($membresActifs, 'id_membre');
            if (!in_array(
                $membreExistant['id_membre'],
                $idsMembres
            )) {
                $membresActifs[] = $membreExistant;
            }
        }
    }
}
/* ========================================
   HISTORIQUE ET RECHERCHE
======================================== */
$sql = "SELECT
            c.id_cotisation,
            c.libelle,
            c.periode,
            c.montant,
            c.date_paiement,
            c.mode_paiement,
            m.numero_membre,
            m.nom,
            m.prenom
        FROM cotisations c
        INNER JOIN membres m ON m.id_membre = c.id_membre";
$parametres = [];
if ($recherche !== '') {
    $sql .= " WHERE m.nom LIKE :nom
              OR m.prenom LIKE :prenom
              OR m.numero_membre LIKE :numero
              OR c.libelle LIKE :libelle
              OR c.periode LIKE :periode";
    $terme = '%' . $recherche . '%';
    $parametres = [
        'nom' => $terme,
        'prenom' => $terme,
        'numero' => $terme,
        'libelle' => $terme,
        'periode' => $terme
    ];
}
$sql .= " ORDER BY c.date_paiement DESC, c.id_cotisation DESC LIMIT 200";
$requete = $connexion->prepare($sql);
$requete->execute($parametres);
$cotisations = $requete->fetchAll();
/* ========================================
   TOTAUX FINANCIERS
======================================== */
$totalMois = (float) $connexion->query(
    "SELECT COALESCE(SUM(montant), 0)
     FROM cotisations
     WHERE date_paiement >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
       AND date_paiement <= CURDATE()"
)->fetchColumn();
$totalGeneral = (float) $connexion->query(
    "SELECT COALESCE(SUM(montant), 0)
     FROM cotisations"
)->fetchColumn();
/* ========================================
   VALEURS DU FORMULAIRE
======================================== */
$valeurFormulaire = $cotisationAModifier ?: [
    'id_cotisation' => '',
    'id_membre' => '',
    'libelle' => '',
    'periode' => $moisDisponibles[(int) date('n') - 1] . ' ' . $anneeActuelle,
    'montant' => '',
    'date_paiement' => date('Y-m-d'),
    'mode_paiement' => 'Especes',
    'notes' => ''
];
$libelleEnregistre = $valeurFormulaire['libelle'];
$libelleStandard = in_array(
    $libelleEnregistre,
    $libellesDisponibles,
    true
);
$libelleFormulaire = $libelleStandard
    ? $libelleEnregistre
    : ($libelleEnregistre !== '' ? 'Autre' : '');
$libelleAutre = $libelleStandard ? '' : $libelleEnregistre;
$notesEnregistrees = $valeurFormulaire['notes'] ?? '';
$notesStandard = in_array(
    $notesEnregistrees,
    $notesDisponibles,
    true
);
$notesFormulaire = $notesStandard
    ? $notesEnregistrees
    : ($notesEnregistrees !== '' ? 'Autre' : '');
$notesAutres = $notesStandard ? '' : $notesEnregistrees;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cotisations - ASC Manager Cambérène</title>
    <link rel="stylesheet" href="style.css?v=4">
</head>
<body>
<?php require_once __DIR__ . '/includes/menu.php'; ?>
<div class="bienvenue">
    <h1>Gestion des cotisations</h1>
    <p>Enregistre, modifie, supprime et imprime les cotisations des membres.</p>
</div>
<?php if ($message !== ''): ?>
    <div class="message <?= $typeMessage === 'succes' ? 'message-succes' : ($typeMessage === 'info' ? 'message-info' : 'message-erreur') ?>">
        <?= e($message) ?>
    </div>
<?php endif; ?>
<div class="grille-statistiques">
    <div class="statistique">
        <p>💰 Cotisations encaissées ce mois</p>
        <h2><?= afficherFCFA($totalMois) ?></h2>
    </div>
    <div class="statistique">
        <p>📊 Total des cotisations</p>
        <h2><?= afficherFCFA($totalGeneral) ?></h2>
    </div>
</div>
<div class="formulaire" id="formulaire-cotisation">
    <h2>
        <?= $cotisationAModifier
            ? '✏️ Modifier la cotisation N° ' . (int) $cotisationAModifier['id_cotisation']
            : '➕ Enregistrer une cotisation' ?>
    </h2>
    <?php if (empty($membresActifs)): ?>
        <div class="message message-info">
            Aucun membre actif disponible. Ajoute d’abord un membre dans la rubrique Gestion des membres.
        </div>
    <?php else: ?>
        <form method="POST" action="cotisations.php">
            <input type="hidden" name="action"
                   value="<?= $cotisationAModifier ? 'modifier' : 'ajouter' ?>">
            <?php if ($cotisationAModifier): ?>
                <input type="hidden" name="id_cotisation"
                       value="<?= (int) $cotisationAModifier['id_cotisation'] ?>">
            <?php endif; ?>
            <div class="grille-formulaire">
                <div class="groupe-formulaire">
                    <label for="id_membre">Membre *</label>
                    <select id="id_membre" name="id_membre" required>
                        <option value="">-- Sélectionner un membre --</option>
                        <?php foreach ($membresActifs as $membre): ?>
                            <option value="<?= (int) $membre['id_membre'] ?>"
                                <?= (string) $valeurFormulaire['id_membre'] === (string) $membre['id_membre'] ? 'selected' : '' ?>>
                                <?= e($membre['prenom'] . ' ' . $membre['nom']
                                    . ' — ' . ($membre['numero_membre'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="groupe-formulaire">
                    <label for="libelle">Libellé *</label>
                    <select id="libelle" name="libelle" required>
                        <option value="">-- Choisir un libellé --</option>
                        <?php foreach ($libellesDisponibles as $option): ?>
                            <option value="<?= e($option) ?>"
                                <?= $libelleFormulaire === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="groupe-formulaire" id="groupe_autre_libelle"
                    <?= $libelleFormulaire === 'Autre' ? '' : 'hidden' ?>>
                    <label for="autre_libelle">Préciser le libellé *</label>
                    <input type="text" id="autre_libelle" name="autre_libelle"
                           maxlength="150" value="<?= e($libelleAutre) ?>"
                           placeholder="Saisir le libellé"
                           <?= $libelleFormulaire === 'Autre' ? 'required' : '' ?>>
                </div>
                <div class="groupe-formulaire">
                    <label for="periode">Période concernée</label>
                    <select id="periode" name="periode">
                        <option value="">-- Choisir un mois --</option>
                        <?php foreach ($periodesDisponibles as $option): ?>
                            <option value="<?= e($option) ?>"
                                <?= ($valeurFormulaire['periode'] ?? '') === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="groupe-formulaire">
                    <label for="montant">Montant en FCFA *</label>
                    <input type="number" id="montant" name="montant"
                           min="1" step="1" required
                           value="<?= e($valeurFormulaire['montant']) ?>"
                           placeholder="Ex. 5000">
                </div>
                <div class="groupe-formulaire">
                    <label for="date_paiement">Date de paiement *</label>
                    <input type="date" id="date_paiement" name="date_paiement"
                           value="<?= e($valeurFormulaire['date_paiement']) ?>"
                           required>
                </div>
                <div class="groupe-formulaire">
                    <label for="mode_paiement">Mode de paiement *</label>
                    <select id="mode_paiement" name="mode_paiement" required>
                        <option value="">-- Choisir un mode --</option>
                        <option value="Especes" <?= $valeurFormulaire['mode_paiement'] === 'Especes' ? 'selected' : '' ?>>Espèces</option>
                        <option value="Wave" <?= $valeurFormulaire['mode_paiement'] === 'Wave' ? 'selected' : '' ?>>Wave</option>
                        <option value="Orange Money" <?= $valeurFormulaire['mode_paiement'] === 'Orange Money' ? 'selected' : '' ?>>Orange Money</option>
                        <option value="Carte bancaire" <?= $valeurFormulaire['mode_paiement'] === 'Carte bancaire' ? 'selected' : '' ?>>Carte bancaire</option>
                        <option value="Virement" <?= $valeurFormulaire['mode_paiement'] === 'Virement' ? 'selected' : '' ?>>Virement</option>
                    </select>
                </div>
                <div class="groupe-formulaire">
                    <label for="notes">Notes</label>
                    <select id="notes" name="notes">
                        <option value="">-- Choisir une note --</option>
                        <?php foreach ($notesDisponibles as $option): ?>
                            <option value="<?= e($option) ?>"
                                <?= $notesFormulaire === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="groupe-formulaire" id="groupe_autres_notes"
                    <?= $notesFormulaire === 'Autre' ? '' : 'hidden' ?>>
                    <label for="autres_notes">Préciser les notes *</label>
                    <input type="text" id="autres_notes" name="autres_notes"
                           value="<?= e($notesAutres) ?>"
                           placeholder="Saisir une note complémentaire"
                           <?= $notesFormulaire === 'Autre' ? 'required' : '' ?>>
                </div>
            </div>
            <p class="texte-gris texte-petit">
                Le numéro du reçu est généré automatiquement.
            </p>
            <div class="actions-formulaire">
                <button type="submit" class="bouton">
                    <?= $cotisationAModifier ? 'Enregistrer les modifications' : 'Enregistrer la cotisation' ?>
                </button>
                <?php if ($cotisationAModifier): ?>
                    <a href="cotisations.php" class="bouton-secondaire">
                        Annuler la modification
                    </a>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
<div class="carte">
    <h2>📋 Historique des cotisations</h2>
    <form method="GET" action="cotisations.php" class="filtres">
        <div class="groupe-formulaire">
            <label for="recherche">Rechercher une cotisation</label>
            <input type="search" id="recherche" name="recherche"
                   value="<?= e($recherche) ?>"
                   placeholder="Nom, prénom, numéro, libellé ou période">
        </div>
        <button type="submit" class="bouton">Rechercher</button>
        <a href="cotisations.php" class="bouton-secondaire">Réinitialiser</a>
    </form>
    <div class="tableau-conteneur">
        <table class="tableau">
            <thead>
                <tr>
                    <th>Reçu N°</th>
                    <th>Membre</th>
                    <th>Libellé</th>
                    <th>Période</th>
                    <th>Montant</th>
                    <th>Date</th>
                    <th>Paiement</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cotisations)): ?>
                    <tr>
                        <td colspan="8">Aucune cotisation enregistrée.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cotisations as $cotisation): ?>
                        <tr>
                            <td>#<?= (int) $cotisation['id_cotisation'] ?></td>
                            <td>
                                <?= e($cotisation['prenom'] . ' ' . $cotisation['nom']) ?>
                            </td>
                            <td><?= e($cotisation['libelle']) ?></td>
                            <td><?= e($cotisation['periode']) ?></td>
                            <td>
                                <strong><?= afficherFCFA($cotisation['montant']) ?></strong>
                            </td>
                            <td>
                                <?= date('d/m/Y', strtotime($cotisation['date_paiement'])) ?>
                            </td>
                            <td><?= e($cotisation['mode_paiement']) ?></td>
                            <td>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a class="bouton bouton-petit"
                                       href="cotisations.php?modifier=<?= (int) $cotisation['id_cotisation'] ?><?= $recherche !== '' ? '&recherche=' . urlencode($recherche) : '' ?>">
                                        Modifier
                                    </a>
                                    <a class="bouton-secondaire bouton-petit"
                                       href="cotisations.php?recu=<?= (int) $cotisation['id_cotisation'] ?>"
                                       target="_blank">
                                        Imprimer
                                    </a>
                                    <form method="POST" action="cotisations.php"
                                          onsubmit="return confirm('Attention : supprimer cette cotisation la retirera définitivement de l’historique. Confirmer la suppression ?');">
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id_cotisation"
                                               value="<?= (int) $cotisation['id_cotisation'] ?>">
                                        <button type="submit" class="bouton-danger bouton-petit">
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
    <p class="texte-gris texte-petit">
        Les 200 cotisations les plus récentes sont affichées.
    </p>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const libelle = document.getElementById('libelle');
    const groupeAutreLibelle = document.getElementById('groupe_autre_libelle');
    const autreLibelle = document.getElementById('autre_libelle');
    const notes = document.getElementById('notes');
    const groupeAutresNotes = document.getElementById('groupe_autres_notes');
    const autresNotes = document.getElementById('autres_notes');
    function actualiserLibelle() {
        const afficher = libelle.value === 'Autre';
        groupeAutreLibelle.hidden = !afficher;
        autreLibelle.required = afficher;
        if (!afficher) {
            autreLibelle.value = '';
        }
    }
    function actualiserNotes() {
        const afficher = notes.value === 'Autre';
        groupeAutresNotes.hidden = !afficher;
        autresNotes.required = afficher;
        if (!afficher) {
            autresNotes.value = '';
        }
    }
    libelle.addEventListener('change', actualiserLibelle);
    notes.addEventListener('change', actualiserNotes);
    actualiserLibelle();
    actualiserNotes();
});
</script>
<?php require_once __DIR__ . '/includes/fin_menu.php'; ?>
</body>
</html>