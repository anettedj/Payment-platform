<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: activity.php");
    exit();
}

$activite_id = intval($_GET['id']);

// Récupérer l'activité
$stmt = $pdo->prepare("SELECT * FROM activites WHERE id = ?");
$stmt->execute([$activite_id]);
$activite = $stmt->fetch();

if (!$activite) {
    header("Location: activity.php");
    exit();
}

// Mettre à jour l'activité
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_activite'])) {
    $nom = htmlspecialchars(trim($_POST['nom']));
    $description = htmlspecialchars(trim($_POST['description']));
    $premier_responsable_titre = htmlspecialchars(trim($_POST['premier_responsable_titre']));
    $premier_responsable_nom = htmlspecialchars(trim($_POST['premier_responsable_nom']));
    $organisateur_titre = htmlspecialchars(trim($_POST['organisateur_titre']));
    $organisateur_nom = htmlspecialchars(trim($_POST['organisateur_nom']));
    $financier_titre = htmlspecialchars(trim($_POST['financier_titre']));
    $financier_nom = htmlspecialchars(trim($_POST['financier_nom']));
    $note_generatrice = htmlspecialchars(trim($_POST['note_generatrice']));
    $periode_execution = $_POST['periode_execution'];
    $centre = htmlspecialchars(trim($_POST['centre']));

    try {
        $stmt = $pdo->prepare("
            UPDATE activites
            SET nom = ?, description = ?, premier_responsable_titre = ?, premier_responsable_nom = ?,
                organisateur_titre = ?, organisateur_nom = ?, financier_titre = ?, financier_nom = ?,
                note_generatrice = ?, periode_execution = ?, centre = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $nom, $description, $premier_responsable_titre, $premier_responsable_nom,
            $organisateur_titre, $organisateur_nom, $financier_titre, $financier_nom,
            $note_generatrice, $periode_execution, $centre, $activite_id
        ]);

        $_SESSION['success'] = "Activité mise à jour avec succès.";
        header("Location: activity.php");
        exit();
    } catch (PDOException $e) {
        $error = "Erreur : " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier Activité</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <section class="form-section">
        <h2>Modifier Activité</h2>
        <?php if (isset($error)) echo "<p class='error'>$error</p>"; ?>
        <?php if (isset($_SESSION['success'])) { echo "<p class='success'>{$_SESSION['success']}</p>"; unset($_SESSION['success']); } ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="nom">Nom de l'Activité</label>
                <input type="text" id="nom" name="nom" value="<?php echo htmlspecialchars($activite['nom']); ?>" required>
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($activite['description']); ?></textarea>
            </div>
            <div class="form-group">
                <label for="premier_responsable_titre">Titre du 1er Responsable</label>
                <input type="text" id="premier_responsable_titre" name="premier_responsable_titre" value="<?php echo htmlspecialchars($activite['premier_responsable_titre']); ?>">
            </div>
            <div class="form-group">
                <label for="premier_responsable_nom">Nom du 1er Responsable</label>
                <input type="text" id="premier_responsable_nom" name="premier_responsable_nom" value="<?php echo htmlspecialchars($activite['premier_responsable_nom']); ?>">
            </div>
            <div class="form-group">
                <label for="organisateur_titre">Titre de l'Organisateur</label>
                <input type="text" id="organisateur_titre" name="organisateur_titre" value="<?php echo htmlspecialchars($activite['organisateur_titre']); ?>">
            </div>
            <div class="form-group">
                <label for="organisateur_nom">Nom de l'Organisateur</label>
                <input type="text" id="organisateur_nom" name="organisateur_nom" value="<?php echo htmlspecialchars($activite['organisateur_nom']); ?>">
            </div>
            <div class="form-group">
                <label for="financier_titre">Titre du Financier</label>
                <input type="text" id="financier_titre" name="financier_titre" value="<?php echo htmlspecialchars($activite['financier_titre']); ?>">
            </div>
            <div class="form-group">
                <label for="financier_nom">Nom du Financier</label>
                <input type="text" id="financier_nom" name="financier_nom" value="<?php echo htmlspecialchars($activite['financier_nom']); ?>">
            </div>
            <div class="form-group">
                <label for="note_generatrice">Note Génératrice</label>
                <input type="text" id="note_generatrice" name="note_generatrice" value="<?php echo htmlspecialchars($activite['note_generatrice']); ?>">
            </div>
            <div class="form-group">
                <label for="periode_execution">Période d'Exécution</label>
                <input type="date" id="periode_execution" name="periode_execution" value="<?php echo $activite['periode_execution']; ?>" required>
            </div>
            <div class="form-group">
                <label for="centre">Centre</label>
                <input type="text" id="centre" name="centre" value="<?php echo htmlspecialchars($activite['centre']); ?>" required>
            </div>
            <button type="submit" name="update_activite" class="btn btn-primary">Mettre à jour</button>
        </form>
    </section>

    <?php include '../includes/footer.php'; ?>
</body>
</html>