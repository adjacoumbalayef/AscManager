<?php
$menus = [
    ['titre' => 'Tableau de bord', 'url' => 'index.php', 'icone' => '🏠'],
    ['titre' => 'Gestion des membres', 'url' => 'membres.php', 'icone' => '👥'],
    ['titre' => 'Cotisations', 'url' => 'cotisations.php', 'icone' => '💰'],
    ['titre' => 'Gestion sportive', 'url' => 'sport.php', 'icone' => '⚽'],
    ['titre' => 'Gestion des joueurs','url' => 'joueurs.php','icone' => '👟'],
    ['titre' => 'Gestion des matchs','url' => 'matchs.php','icone' => '🏆'],
    ['titre' => 'École de foot','url' => 'ecole_foot.php','icone' => '⚽'],
    ['titre' => 'Reçus et paiements','url' => 'recus.php','icone' => '🧾'],
    ['titre' => 'Activités culturelles', 'url' => 'activites.php', 'icone' => '🎭'],
    ['titre' => 'Recettes et dépenses', 'url' => 'finances.php', 'icone' => '📊'],
    ['titre' => 'Partenaires', 'url' => 'partenaires.php', 'icone' => '🤝'],
    ['titre' => 'Matériel', 'url' => 'materiels.php', 'icone' => '🎽'],
    ['titre' => 'Documents', 'url' => 'documents.php', 'icone' => '📄'],
    ['titre' => 'Rapports', 'url' => 'rapports.php', 'icone' => '📈'],
    ['titre' => 'Paramètres', 'url' => 'parametres.php', 'icone' => '⚙️']
];

$pageActuelle = basename($_SERVER['PHP_SELF']);
?>

<div class="application">
    <aside class="menu-lateral">
        <div class="logo-icone">
            <img src="assets/images/logo-asc.JPG" alt="Logo ASC Cambérène">
            
        </div>

        <nav class="navigation">
            <?php foreach ($menus as $menu): ?>
                <a
                    href="<?= htmlspecialchars($menu['url']) ?>"
                    class="lien-menu <?= $pageActuelle === $menu['url'] ? 'actif' : '' ?>"
                >
                    <span><?= $menu['icone'] ?></span>
                    <span><?= htmlspecialchars($menu['titre']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="menu-bas">
            <p>ASC Manager Cambérène</p>
            <small>Gestion de l'association</small>
        </div>
    </aside>

    <div class="contenu-application">
        <header class="barre-haute">
            <div>
                <h3>ASC Manager Cambérène</h3>
                <p>Bienvenue dans votre espace de gestion</p>
            </div>
            <span class="badge-statut">● Application locale</span>
        </header>
        <main class="contenu-principal">