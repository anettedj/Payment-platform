<?php
session_start();
include '../includes/config.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: ../pages/login.php");
    exit();
}
try {
    $stmt1 = $pdo->query("SELECT COUNT(*) AS total_activites FROM activites");
    $activites = $stmt1->fetch(PDO::FETCH_ASSOC)['total_activites'];

    $stmt2 = $pdo->query("SELECT COUNT(*) AS total_participants FROM participants");
    $participants = $stmt2->fetch(PDO::FETCH_ASSOC)['total_participants'];

    $stmt3 = $pdo->query("SELECT COUNT(*) AS total_documents FROM documents");
    $documents = $stmt3->fetch(PDO::FETCH_ASSOC)['total_documents'];

   $stmt4 = $pdo->query("SELECT created_at FROM activites ORDER BY created_at DESC LIMIT 1");
    $last_activity = $stmt4->fetch(PDO::FETCH_ASSOC);
    $last_date = $last_activity ? date("d M Y", strtotime($last_activity['created_at'])) : 'Aucune activité';

    $stmt5 = $pdo->query("SELECT id, nom AS nom_activite, created_at AS date_activite, description FROM activites ORDER BY created_at DESC LIMIT 5");
    $dernieres_activites = $stmt5->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    echo "Erreur : " . $e->getMessage();
    // Pour éviter l'erreur sur $dernieres_activites plus bas :
    $dernieres_activites = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <!-- Inclure Bootstrap pour compatibilité avec documents.php -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>


<body>
    <?php include '../includes/header.php'; ?>

    <section class="dashboard-container">
        <!-- Menu gauche -->
        <div class="sidebar">
            <h2 style="color: white;">MENU</h2>
            <ul>
                <li><a href="../pages/activity.php">🎯Activités</a></li>
                <li><a href="../pages/participant.php">🧑‍🤝‍🧑Participants</a></li>
                <li><a href="../pages/documents.php">📁Documents</a></li>
                <li><a href="../pages/manage.php">📝Gestion des données</a></li>
                <li><a href="../pages/search.php">🔍Rechercher Participant</a></li>
                <li><a href="../pages/logout.php">🔚Déconnexion</a></li>
            </ul>
        </div>

        <!-- Contenu principal -->
        <div class="main-content">
            <h2 style="color: green; text-align: center;">Bienvenue, <?php echo htmlspecialchars($_SESSION['role'] == 'admin' ? 'Administrateur' : 'Financier'); ?> !</h2>
            <!-- Cartes de statistiques -->
<div class="stat-cards">
    <div class="card stat">
        <h4>Activités</h4>
        <p><?php echo $activites; ?></p>
    </div>
    <div class="card stat">
        <h4>Participants</h4>
        <p><?php echo $participants; ?></p>
    </div>
    <div class="card stat">
        <h4>Documents</h4>
        <p><?php echo $documents; ?></p>
    </div>
</div>
            <p>Sélectionnez un élément du menu pour commencer.</p>

           <!--  <img src="../assets/uploads/gestion7.jpg" alt="Image du tableau de bord" class="img"> -->

        <!-- Après l'image -->
<h3>Dernières activités</h3>
<?php if (count($dernieres_activites) > 0): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Nom de l'activité</th>
                <th>Date</th>
                <th>Description</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($dernieres_activites as $activite): ?>
                <tr>
                    <td><?= htmlspecialchars($activite['nom_activite']) ?></td>
                    <td><?= date("d/m/Y", strtotime($activite['date_activite'])) ?></td>
                    <td><?= htmlspecialchars($activite['description']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p>Aucune activité récente trouvée.</p>
<?php endif; ?>


        </div>

    </section>


    <!-- Inclure le script Bootstrap pour documents.php -->
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
      <?php include '../includes/footer.php'; ?>
</body>
</html>
