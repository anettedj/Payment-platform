<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: participant.php");
    exit();
}

$participant_id = intval($_GET['id']);
$error = null;

// Récupérer les informations du participant
try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.matricule_ifu, p.nom, p.titre, p.date_naissance, p.lieu_naissance, p.diplome, cb.banque, cb.numero_compte, cb.rib_path
        FROM participants p
        LEFT JOIN comptes_bancaires cb ON p.id = cb.participant_id
        WHERE p.id = ?
    ");
    $stmt->execute([$participant_id]);
    $participant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$participant) {
        header("Location: participant.php");
        exit();
    }
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération du participant : " . $e->getMessage();
}

// Mettre à jour le participant
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_participant'])) {
    $matricule_ifu = htmlspecialchars(trim($_POST['matricule_ifu']));
    $nom = htmlspecialchars(trim($_POST['nom']));
    $titre = htmlspecialchars(trim($_POST['titre']));
    $date_naissance = $_POST['date_naissance'];
    $lieu_naissance = htmlspecialchars(trim($_POST['lieu_naissance']));
    $diplome = htmlspecialchars(trim($_POST['diplome']));
    $banque = htmlspecialchars(trim($_POST['banque']));
    $numero_compte = htmlspecialchars(trim($_POST['numero_compte']));

    // Validation des champs requis
    if (empty($nom)) {
        $error = "Le nom est requis.";
    } elseif (empty($titre)) {
        $error = "Le titre est requis.";
    }

    // Gestion du fichier RIB (PDF)
    $rib_path = $participant['rib_path'];
    if (isset($_FILES['rib_path']) && $_FILES['rib_path']['error'] == 0) {
        $allowed_types = ['application/pdf'];
        if (in_array($_FILES['rib_path']['type'], $allowed_types)) {
            $rib_dir = '../ribs/';
            if (!is_dir($rib_dir)) {
                mkdir($rib_dir, 0777, true);
            }
            $rib_path = $rib_dir . uniqid() . '.pdf';
            move_uploaded_file($_FILES['rib_path']['tmp_name'], $rib_path);
            // Supprimer l'ancien RIB s'il existe
            if ($participant['rib_path'] && file_exists($participant['rib_path'])) {
                unlink($participant['rib_path']);
            }
        } else {
            $error = "Veuillez uploader un fichier PDF.";
        }
    }

    if (!$error) {
        try {
            // Mettre à jour le participant
            $stmt = $pdo->prepare("
                UPDATE participants
                SET matricule_ifu = ?, nom = ?, titre = ?, date_naissance = ?, lieu_naissance = ?, diplome = ?
                WHERE id = ?
            ");
            $stmt->execute([$matricule_ifu, $nom, $titre, $date_naissance, $lieu_naissance, $diplome, $participant_id]);

            // Supprimer le compte bancaire si banque et numéro sont vides
            if (!$banque && !$numero_compte) {
                $stmt = $pdo->prepare("DELETE FROM comptes_bancaires WHERE participant_id = ?");
                $stmt->execute([$participant_id]);
                if ($rib_path && file_exists($rib_path)) {
                    unlink($rib_path);
                }
                $rib_path = null;
            }

            // Mettre à jour ou insérer le compte bancaire
            $stmt = $pdo->prepare("
                SELECT id FROM comptes_bancaires WHERE participant_id = ?
            ");
            $stmt->execute([$participant_id]);
            if ($stmt->fetch()) {
                // Mettre à jour
                $stmt = $pdo->prepare("
                    UPDATE comptes_bancaires
                    SET banque = ?, numero_compte = ?, rib_path = ?
                    WHERE participant_id = ?
                ");
                $stmt->execute([$banque, $numero_compte, $rib_path, $participant_id]);
            } else {
                // Insérer
                if ($banque && $numero_compte) {
                    $stmt = $pdo->prepare("
                        INSERT INTO comptes_bancaires (participant_id, banque, numero_compte, rib_path)
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->execute([$participant_id, $banque, $numero_compte, $rib_path]);
                }
            }

            $_SESSION['success'] = "Participant mis à jour avec succès.";
            header("Location: participant.php");
            exit();
        } catch (PDOException $e) {
            if ($e->getCode() == 23000 && strpos($e->getMessage(), 'uk_matricule_ifu') !== false) {
                $error = "Ce matricule/IFU existe déjà.";
            } else {
                $error = "Erreur lors de la mise à jour du participant : " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier Participant</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <section class="form-section">
        <h2>Modifier Participant</h2>
        <?php if (isset($error)): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <p class="success"><?= htmlspecialchars($_SESSION['success']) ?></p>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data">
            <div class="form-group">
                <label for="matricule_ifu">Matricule/IFU</label>
                <input type="text" id="matricule_ifu" name="matricule_ifu" value="<?= htmlspecialchars($participant['matricule_ifu']) ?>" required>
            </div>
            <div class="form-group">
                <label for="nom">Nom Complet</label>
                <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($participant['nom']) ?>" required>
            </div>
            <div class="form-group">
                <label for="titre">Titre</label>
                <input type="text" id="titre" name="titre" value="<?= htmlspecialchars($participant['titre']) ?>" required>
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de Naissance</label>
                <input type="date" id="date_naissance" name="date_naissance" value="<?= htmlspecialchars($participant['date_naissance']) ?>" required>
            </div>
            <div class="form-group">
                <label for="lieu_naissance">Lieu de Naissance</label>
                <input type="text" id="lieu_naissance" name="lieu_naissance" value="<?= htmlspecialchars($participant['lieu_naissance']) ?>" required>
            </div>
            <div class="form-group">
                <label for="diplome">Diplôme le plus élevé</label>
                <input type="text" id="diplome" name="diplome" value="<?= htmlspecialchars($participant['diplome']) ?>" required>
            </div>
            <div class="form-group">
                <label for="banque">Banque</label>
                <input type="text" id="banque" name="banque" value="<?= htmlspecialchars($participant['banque'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="numero_compte">Numéro de Compte</label>
                <input type="text" id="numero_compte" name="numero_compte" value="<?= htmlspecialchars($participant['numero_compte'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="rib_path">Relevé d'Identité Bancaire (PDF)</label>
                <input type="file" id="rib_path" name="rib_path" accept="application/pdf">
                <?php if ($participant['rib_path']): ?>
                    <p>Fichier actuel : <a href="<?= htmlspecialchars($participant['rib_path']) ?>" download>Télécharger</a></p>
                <?php endif; ?>
            </div>
            <button type="submit" name="update_participant" class="btn btn-primary">Mettre à jour</button>
        </form>
    </section>

    <a href="participant.php" class="btn btn-outline-secondary mb-3">Retour</a>
    <?php include '../includes/footer.php'; ?>
</body>
</html>