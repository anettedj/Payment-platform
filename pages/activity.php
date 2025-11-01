<?php
session_start();
include '../includes/config.php';

// Activer l'affichage des erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Désactiver le cache
header("Cache-Control: no-cache, must-revalidate");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Ajouter une activité
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_activite'])) {
    $nom = htmlspecialchars(trim($_POST['nom']));
    $description = htmlspecialchars(trim($_POST['description'] ?? ''));
    $premier_responsable_titre = htmlspecialchars(trim($_POST['premier_responsable_titre'] ?? ''));
    $premier_responsable_nom = htmlspecialchars(trim($_POST['premier_responsable_nom'] ?? ''));
    $organisateur_titre = htmlspecialchars(trim($_POST['organisateur_titre'] ?? ''));
    $organisateur_nom = htmlspecialchars(trim($_POST['organisateur_nom'] ?? ''));
    $financier_titre = htmlspecialchars(trim($_POST['financier_titre'] ?? ''));
    $financier_nom = htmlspecialchars(trim($_POST['financier_nom'] ?? ''));
    $note_generatrice = htmlspecialchars(trim($_POST['note_generatrice'] ?? ''));
    $periode_execution = $_POST['periode_execution'];
    $centre = htmlspecialchars(trim($_POST['centre']));

    // Vérifier les champs obligatoires
    if (empty($nom) || empty($periode_execution) || empty($centre)) {
        $error = "Les champs Nom, Période d'exécution et Centre sont obligatoires.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO activites (
                    nom, description, premier_responsable_titre, premier_responsable_nom,
                    organisateur_titre, organisateur_nom, financier_titre, financier_nom,
                    note_generatrice, periode_execution, centre
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $result = $stmt->execute([
                $nom, $description, $premier_responsable_titre, $premier_responsable_nom,
                $organisateur_titre, $organisateur_nom, $financier_titre, $financier_nom,
                $note_generatrice, $periode_execution, $centre
            ]);

            if ($result) {
                $_SESSION['success'] = "Activité ajoutée avec succès.";
            } else {
                $error = "Échec de l'insertion de l'activité.";
            }
        } catch (PDOException $e) {
            $error = "Erreur lors de l'insertion : " . $e->getMessage();
        }
    }
}

// Récupérer la liste des activités
try {
    $stmt = $pdo->query("SELECT * FROM activites ORDER BY periode_execution DESC");
    $activites = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération des activités : " . $e->getMessage();
    $activites = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Activités</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <section class="form-section">
        <h2 style="color: green;">Ajouter une Activité</h2>
        <?php if (isset($error)): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <p class="success"><?php echo htmlspecialchars($_SESSION['success']); ?></p>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="nom">Nom de l'Activité *</label>
                <input type="text" id="nom" name="nom" required>
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="4"></textarea>
            </div>
            <div class="form-group">
                <label for="premier_responsable_titre">Titre du 1er Responsable</label>
                <input type="text" id="premier_responsable_titre" name="premier_responsable_titre">
            </div>
            <div class="form-group">
                <label for="premier_responsable_nom">Nom du 1er Responsable</label>
                <input type="text" id="premier_responsable_nom" name="premier_responsable_nom">
            </div>
            <div class="form-group">
                <label for="organisateur_titre">Titre de l'Organisateur</label>
                <input type="text" id="organisateur_titre" name="organisateur_titre">
            </div>
            <div class="form-group">
                <label for="organisateur_nom">Nom de l'Organisateur</label>
                <input type="text" id="organisateur_nom" name="organisateur_nom">
            </div>
            <div class="form-group">
                <label for="financier_titre">Titre du Financier</label>
                <input type="text" id="financier_titre" name="financier_titre">
            </div>
            <div class="form-group">
                <label for="financier_nom">Nom du Financier</label>
                <input type="text" id="financier_nom" name="financier_nom">
            </div>
            <div class="form-group">
                <label for="note_generatrice">Note Génératrice</label>
                <input type="text" id="note_generatrice" name="note_generatrice">
            </div>
            <div class="form-group">
                <label for="periode_execution">Période d'Exécution *</label>
                <input type="date" id="periode_execution" name="periode_execution" required>
            </div>
            <div class="form-group">
                <label for="centre">Centre *</label>
                <input type="text" id="centre" name="centre" required>
            </div>
            <button type="submit" name="add_activite" class="btn btn-primary">Ajouter</button>
        </form>
    </section>

    <section class="list-section">
        <h2>Liste des Activités</h2>
        <?php if (empty($activites)): ?>
            <p>Aucune activité enregistrée.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Période</th>
                        <th>Centre</th>
                        <th>1er Responsable</th>
                        <th>Organisateur</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activites as $a): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($a['nom']); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($a['periode_execution'])); ?></td>
                            <td><?php echo htmlspecialchars($a['centre']); ?></td>
                            <td><?php echo htmlspecialchars($a['premier_responsable_nom'] . ' (' . $a['premier_responsable_titre'] . ')'); ?></td>
                            <td><?php echo htmlspecialchars($a['organisateur_nom'] . ' (' . $a['organisateur_titre'] . ')'); ?></td>
                            <td>
                                <a href="edit_activite.php?id=<?php echo $a['id']; ?>">Modifier</a>
                                <a href="delete_activite.php?id=<?php echo $a['id']; ?>" onclick="return confirm('Voulez-vous vraiment supprimer cette activité ?');">Supprimer</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
    <a href="../pages/dashboard.php" class="btn btn-outline-secondary mb-3">Retour au tableau de bord</a>

    <?php include '../includes/footer.php'; ?>
</body>
</html>