<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: participant.php");
    exit();
}

$participant_id = intval($_GET['id']);

try {
    // Supprimer le participant (le compte bancaire sera supprimé automatiquement via CASCADE)
    $stmt = $pdo->prepare("DELETE FROM participants WHERE id = ?");
    $stmt->execute([$participant_id]);

    $_SESSION['success'] = "Participant supprimé avec succès.";
    header("Location: participant.php");
    exit();
} catch (PDOException $e) {
    $_SESSION['error'] = "Erreur : " . $e->getMessage();
    header("Location: participant.php");
    exit();
}
?>