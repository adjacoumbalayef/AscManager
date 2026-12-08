<?php
require_once __DIR__ . '/config/connexion.php';

$recu = null;
$erreur = '';

$code = trim($_GET['code'] ?? '');

if ($code === '' || !preg_match('/^[a-f0-9]{64}$/i', $code)) {
    $erreur = 'Le code de vérification est invalide.';
} else {
    $requete = $connexion->prepare(
        "SELECT numero_recu, type_operation, rubrique, description,
                montant, mode_paiement, statut, date_operation
         FROM recus_asc
         WHERE code_verification = :code
         LIMIT 1"
    );
    $requete->execute([':code' => $code]);
    $recu = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$recu) {
        $erreur = 'Aucun reçu ne correspond à ce code.';
    }
}

function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vérification du reçu - ASC Cambérène</title>
    <link rel="stylesheet" href="style.css?v=3">
    <style>
        .verification-page {
            max-width: 650px;
            margin: 35px auto;
            padding: 25px;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.08);
        }
        .verification-entete {
            text-align: center;
            padding-bottom: 18px;
            border-bottom: 1px solid #ddd;
            margin-bottom: 20px;
        }
        .verification-entete h1 { color: #198754; }
        .verification-detail {
            padding: 12px;
            margin-bottom: 10px;
            background: #f6f8f6;
            border-radius: 8px;
        }
        .verification-detail strong {
            display: block;
            color: #555;
            margin-bottom: 4px;
        }
        .verification-valide {
            color: #198754;
            font-weight: bold;
        }
        .verification-attente {
            color: #946200;
            font-weight: bold;
        }
        .verification-erreur {
            color: #b42318;
            background: #fff1f0;
            padding: 15px;
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <div class="verification-page">
        <div class="verification-entete">
            <h1>ASC Cambérène</h1>
            <p>Vérification officielle d’un reçu</p>
        </div>

        <?php if ($erreur !== ''): ?>
            <div class="verification-erreur">
                <strong>Vérification impossible</strong>
                <p><?= e($erreur) ?></p>
            </div>
        <?php elseif ($recu): ?>
            <p class="verification-valide">
                ✓ Reçu retrouvé dans le système
            </p>

            <div class="verification-detail">
                <strong>Numéro du reçu</strong>
                <?= e($recu['numero_recu']) ?>
            </div>

            <div class="verification-detail">
                <strong>Type d’opération</strong>
                <?= $recu['type_operation'] === 'Recette'
                    ? 'Recette — argent reçu par l’ASC'
                    : 'Dépense — argent payé par l’ASC' ?>
            </div>

            <div class="verification-detail">
                <strong>Rubrique</strong>
                <?= e($recu['rubrique']) ?>
            </div>

            <div class="verification-detail">
                <strong>Description</strong>
                <?= e($recu['description']) ?>
            </div>

            <div class="verification-detail">
                <strong>Montant</strong>
                <?= number_format((float) $recu['montant'], 0, ',', ' ') ?> FCFA
            </div>

            <div class="verification-detail">
                <strong>Mode de paiement</strong>
                <?= e($recu['mode_paiement']) ?>
            </div>

            <div class="verification-detail">
                <strong>Date de l’opération</strong>
                <?= e(date('d/m/Y à H:i', strtotime($recu['date_operation']))) ?>
            </div>

            <div class="verification-detail">
                <strong>Statut du paiement</strong>
                <?php if ($recu['statut'] === 'Paye'): ?>
                    <span class="verification-valide">Payé / confirmé</span>
                <?php else: ?>
                    <span class="verification-attente">
                        En attente de vérification — paiement non confirmé
                    </span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>