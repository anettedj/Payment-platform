<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: /plateforme_paiements/pages/login.php");
    exit();
}

$participants = [];
$error = '';
$search_query = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['search'])) {
    $search_query = trim($_POST['search_query'] ?? '');
    if ($search_query) {
        try {
            $stmt = $pdo->prepare("
                SELECT id, matricule_ifu, nom, niveau_etudes, date_naissance, lieu_naissance
                FROM participants
                WHERE matricule_ifu LIKE ? OR nom LIKE ?
            ");
            $stmt->execute(["%$search_query%", "%$search_query%"]);
            $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $error = "Erreur lors de la recherche : " . $e->getMessage();
        }
    } else {
        $error = "Veuillez entrer un terme de recherche.";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rechercher un Participant</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/plateforme_paiements/assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <div class="container">
        <h1 class="mb-4">Rechercher un Participant</h1>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="mb-4">
            <input type="hidden" name="search" value="1">
            <div class="input-group">
                <input type="text" class="form-control" name="search_query" placeholder="Matricule/IFU ou Nom" value="<?php echo htmlspecialchars($search_query); ?>">
                <button type="submit" class="btn btn-primary">Rechercher</button>
            </div>
        </form>

        <?php if ($participants): ?>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>Matricule/IFU</th>
                        <th>Nom</th>
                        <th>Date de Naissance</th>
                        <th>Lieu de Naissance</th>
                        <th>Activités</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($participants as $participant): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($participant['matricule_ifu']); ?></td>
                            <td><?php echo htmlspecialchars($participant['nom']); ?></td>
                            <td><?php echo htmlspecialchars($participant['date_naissance']); ?></td>
                            <td><?php echo htmlspecialchars($participant['lieu_naissance']); ?></td>
                            <td>
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT a.id, a.nom
                                    FROM activites a
                                    JOIN roles_activites ra ON a.id = ra.activite_id
                                    WHERE ra.participant_id = ?
                                ");
                                $stmt->execute([$participant['id']]);
                                $activites = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                if ($activites) {
                                    foreach ($activites as $activite) {
                                        echo htmlspecialchars($activite['nom']) . "<br>";
                                    }
                                } else {
                                    echo "Aucune activité";
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <a href="/plateforme_paiements/pages/dashboard.php" class="btn btn-secondary">Retour au tableau de bord</a>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/footer.php'; ?>
</body>
</html>