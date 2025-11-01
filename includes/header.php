
<header class="navbar">
    <div class="logo">
        <a href="/plateforme_paiements/index.php">Plateforme de Paiements</a>
    </div>
    <ul class="nav-links">
        <li><a href="/plateforme_paiements/index.php">Accueil</a></li>
        <?php if (isset($_SESSION['user_id'])): ?>
            <li><a href="/plateforme_paiements/pages/register.php">Inscription</a></li>
            <li><a href="/plateforme_paiements/pages/manage.php">Gestion</a> </li>
            <li><a href="/plateforme_paiements/pages/documents.php">Documents</a></li>
             <li><a href="/plateforme_paiements/pages/search.php">Recherche</a></li>
            <li><a href="/plateforme_paiements/pages/logout.php">Déconnexion</a></li>
        <?php else: ?>
            <li><a href="/plateforme_paiements/pages/login.php">Connexion</a></li>
            <li><a href="/plateforme_paiements/pages/register.php">Inscription</a></li>
        <?php endif; ?>
    </ul>
</header>

