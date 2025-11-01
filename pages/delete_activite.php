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

try {
    // Supprimer l'activité (les rôles et documents seront supprimés via CASCADE)
    $stmt = $pdo->prepare("DELETE FROM activites WHERE id = ?");
    $stmt->execute([$activite_id]);

    $_SESSION['success'] = "Activité supprimée avec succès.";
    header("Location: activity.php");
    exit();
} catch (PDOException $e) {
    $_SESSION['error'] = "Erreur : " . $e->getMessage();
    header("Location: activity.php");
    exit();
}
?>