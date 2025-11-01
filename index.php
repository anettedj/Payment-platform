<?php
session_start();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plateforme de Gestion des Paiements</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <!-- Section Héroïque -->
    <section class="hero">
        <div class="hero-overlay">
            <div class="hero-content">
                <h1>Gérez vos Paiements en Toute Simplicité</h1>
                <p>Une plateforme intuitive pour organiser, suivre et générer les paiements de vos activités professionnelles.</p>
                <a href="/plateforme_paiements/pages/register.php" class="btn btn-primary">Commencer Maintenant</a>
            </div>
        </div>
    </section>

    <!-- Section Fonctionnalités (réduite) -->
    <section class="features">
        <h2>Nos Fonctionnalités Clés</h2>
        <div class="feature-grid">
            <div class="feature-item">
                <img src="assets/Uploads/gestion2.jpg" alt="Gestion Participants">
                <h3>Gestion des Participants</h3>
                <p>Ajoutez et gérez facilement les informations des participants.</p>
            </div>
            <div class="feature-item">
                <img src="assets/Uploads/gestion3.jpg" alt="Suivi Activités">
                <h3>Suivi des Activités</h3>
                <p>Planifiez et suivez toutes vos activités en un seul endroit.</p>
            </div>
            <div class="feature-item">
                <img src="assets/Uploads/gestion5.jpg" alt="Génération PDF">
                <h3>Génération de Documents</h3>
                <p>Créez des états de paiement et autres documents en PDF.</p>
            </div>
        </div>
    </section>

    <!-- Section À Propos -->
    <section class="about-section">
        <div class="about-content">
            <h2>Pourquoi Choisir Notre Plateforme ?</h2>
            <p>Simplifiez la gestion de vos paiements avec des outils puissants et intuitifs.</p>
            <ul class="about-features">
                <li><span>Gestion efficace des participants et de leurs données bancaires.</span></li>
                <li><span>Suivi précis des activités en temps réel.</span></li>
                <li><span>Génération rapide de documents professionnels.</span></li>
                <li><span>Accès instantané aux RIB téléchargeables.</span></li>
            </ul>
            <a href="/plateforme_paiements/pages/login.php" class="btn btn-primary">Cliquez ici pour vous connecter</a>
        </div>
    </section>

    <!-- Section Témoignages -->
    <section class="testimonials-section">
        <h2>Ce Que Nos Utilisateurs Pensent</h2>
        <div class="testimonials-grid">
            <div class="testimonial-item">
                <p>"Cette plateforme a transformé la façon dont nous gérons les paiements. Tout est clair et rapide !"</p>
                <h4>Aminata D., Financière</h4>
            </div>
            <div class="testimonial-item">
                <p>"L’interface est intuitive, et la génération de PDF est un vrai gain de temps."</p>
                <h4>Jean K., Organisateur</h4>
            </div>
            <div class="testimonial-item">
                <p>"Je peux enfin suivre toutes mes activités en un seul endroit. Excellent travail !"</p>
                <h4>Fatima S., Administratrice</h4>
            </div>
        </div>
    </section>
     <!-- Section Statistiques -->
     <section class="stats-section">
        <h2>Notre Impact en Chiffres</h2>
        <div class="stats-grid">
            <div class="stat-item">
                <h3>500+</h3>
                <p>Utilisateurs Actifs</p>
            </div>
            <div class="stat-item">
                <h3>1000+</h3>
                <p>Activités Gérées</p>
            </div>
            <div class="stat-item">
                <h3>10 000+</h3>
                <p>Paiements Traités</p>
            </div>
        </div>
    </section>

    <!-- Section Appel à l’Action -->
    <section class="cta-section">
        <h2>Prêt à Optimiser Vos Paiements ?</h2>
        <p>Rejoignez notre plateforme dès aujourd’hui et découvrez une gestion simplifiée.</p>
        <a href="/plateforme_paiements/pages/register.php" class="btn btn-primary">Inscrivez-vous</a>
    </section>

    <?php include 'includes/footer.php'; ?>
</body>
</html>