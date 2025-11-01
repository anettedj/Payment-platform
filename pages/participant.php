<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Session non valide']);
        exit();
    }
    header("Location: login.php");
    exit();
}

$error = null;

// Ajouter un participant
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_participant'])) {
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

    // Gestion du fichier RIB
    $rib_path = null;
    if (isset($_FILES['rib_path']) && $_FILES['rib_path']['error'] == 0) {
        $allowed_types = ['application/pdf'];
        if (in_array($_FILES['rib_path']['type'], $allowed_types)) {
            $rib_dir = '../ribs/';
            if (!is_dir($rib_dir)) {
                mkdir($rib_dir, 0777, true);
            }
            $rib_path = $rib_dir . uniqid() . '.pdf';
            if (!move_uploaded_file($_FILES['rib_path']['tmp_name'], $rib_path)) {
                $error = "Erreur lors de l'upload du fichier RIB.";
            }
        } else {
            $error = "Veuillez uploader un fichier PDF.";
        }
    }

    if (!$error) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO participants (matricule_ifu, nom, titre, date_naissance, lieu_naissance, diplome)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$matricule_ifu, $nom, $titre, $date_naissance, $lieu_naissance, $diplome]);
            $participant_id = $pdo->lastInsertId();

            if ($banque && $numero_compte) {
                $stmt = $pdo->prepare("
                    INSERT INTO comptes_bancaires (participant_id, banque, numero_compte, rib_path)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$participant_id, $banque, $numero_compte, $rib_path]);
            }

            $_SESSION['success'] = "Participant ajouté avec succès.";
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => $_SESSION['success']]);
                unset($_SESSION['success']);
                exit();
            }
            header("Location: participant.php");
            exit();
        } catch (PDOException $e) {
            if ($e->getCode() == 23000 && strpos($e->getMessage(), 'uk_matricule_ifu') !== false) {
                $error = "Ce matricule/IFU existe déjà.";
            } else {
                $error = "Erreur lors de l'ajout du participant : " . $e->getMessage();
            }
        }
    }
}

// Récupérer la liste des participants
try {
    $stmt = $pdo->query("
        SELECT p.id, p.matricule_ifu, p.nom, p.titre, p.date_naissance, p.lieu_naissance, p.diplome, cb.banque, cb.numero_compte, cb.rib_path
        FROM participants p
        LEFT JOIN comptes_bancaires cb ON p.id = cb.participant_id
    ");
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération des participants : " . $e->getMessage();
}

// Si c'est une requête AJAX, retourner uniquement le contenu
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    ob_start();
?>
    <section class="form-section">
        <h2>Ajouter un Participant</h2>
        <?php if ($error): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <p class="success"><?= htmlspecialchars($_SESSION['success']) ?></p>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <form method="POST" action="participant.php" enctype="multipart/form-data">
            <div class="form-group">
                <label for="matricule_ifu">Matricule/IFU</label>
                <input type="text" id="matricule_ifu" name="matricule_ifu" required />
            </div>
            <div class="form-group">
                <label for="nom">Nom Complet</label>
                <input type="text" id="nom" name="nom" required />
            </div>
            <div class="form-group">
                <label for="titre">Titre</label>
                <input type="text" id="titre" name="titre" required />
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de Naissance</label>
                <input type="date" id="date_naissance" name="date_naissance" required />
            </div>
            <div class="form-group">
                <label for="lieu_naissance">Lieu de Naissance</label>
                <input type="text" id="lieu_naissance" name="lieu_naissance" required />
            </div>
            <div class="form-group">
                <label for="diplome">Diplôme le plus élevé</label>
                <input type="text" id="diplome" name="diplome" required />
            </div>
            <div class="form-group">
                <label for="banque">Banque</label>
                <input type="text" id="banque" name="banque" />
            </div>
            <div class="form-group">
                <label for="numero_compte">Numéro de Compte</label>
                <input type="text" id="numero_compte" name="numero_compte" />
            </div>
            <div class="form-group">
                <label for="rib_path">Relevé d'Identité Bancaire (PDF)</label>
                <input type="file" id="rib_path" name="rib_path" accept="application/pdf" />
            </div>
            <button type="submit" name="add_participant" class="btn btn-primary">Ajouter</button>
        </form>
    </section>

    <section class="list-section">
        <h2>Liste des Participants</h2>
        <table>
            <thead>
                <tr>
                    <th>Matricule/IFU</th>
                    <th>Nom</th>
                    <th>Titre</th>
                    <th>Date de Naissance</th>
                    <th>Lieu de Naissance</th>
                    <th>Diplôme</th>
                    <th>Banque</th>
                    <th>Numéro de Compte</th>
                    <th>RIB</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($participants)): ?>
                    <?php foreach ($participants as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars($p['matricule_ifu']) ?></td>
                            <td><?= htmlspecialchars($p['nom']) ?></td>
                            <td><?= htmlspecialchars($p['titre']) ?></td>
                            <td><?= htmlspecialchars(date('d/m/Y', strtotime($p['date_naissance']))) ?></td>
                            <td><?= htmlspecialchars($p['lieu_naissance']) ?></td>
                            <td><?= htmlspecialchars($p['diplome']) ?></td>
                            <td><?= htmlspecialchars($p['banque'] ?? '') ?></td>
                            <td><?= htmlspecialchars($p['numero_compte'] ?? '') ?></td>
                            <td>
                                <?php if (!empty($p['rib_path'])): ?>
                                    <a href="<?= htmlspecialchars($p['rib_path']) ?>" download>Télécharger</a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="edit_participant.php?id=<?= $p['id'] ?>">Modifier</a>
                                <a href="delete_participant.php?id=<?= $p['id'] ?>" onclick="return confirm('Voulez-vous vraiment supprimer ce participant ?');">Supprimer</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10">Aucun participant trouvé.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
<?php
    $content = ob_get_clean();
    echo $content;
    exit();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Gestion des Participants</title>
    <link rel="stylesheet" href="../assets/css/styles.css" />
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <div class="main-content">
        <section class="form-section">
            <h2>Ajouter un Participant</h2>
            <?php if ($error): ?>
                <p class="error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <?php if (isset($_SESSION['success'])): ?>
                <p class="success"><?= htmlspecialchars($_SESSION['success']) ?></p>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="matricule_ifu">Matricule/IFU</label>
                    <input type="text" id="matricule_ifu" name="matricule_ifu" required />
                </div>
                <div class="form-group">
                    <label for="nom">Nom Complet</label>
                    <input type="text" id="nom" name="nom" required />
                </div>
                <div class="form-group">
                    <label for="titre">Titre</label>
                    <input type="text" id="titre" name="titre" required />
                </div>
                <div class="form-group">
                    <label for="date_naissance">Date de Naissance</label>
                    <input type="date" id="date_naissance" name="date_naissance" required />
                </div>
                <div class="form-group">
                    <label for="lieu_naissance">Lieu de Naissance</label>
                    <input type="text" id="lieu_naissance" name="lieu_naissance" required />
                </div>
                <div class="form-group">
                    <label for="diplome">Diplôme le plus élevé</label>
                    <input type="text" id="diplome" name="diplome" required />
                </div>
                <div class="form-group">
                    <label for="banque">Banque</label>
                    <input type="text" id="banque" name="banque" />
                </div>
                <div class="form-group">
                    <label for="numero_compte">Numéro de Compte</label>
                    <input type="text" id="numero_compte" name="numero_compte" />
                </div>
                <div class="form-group">
                    <label for="rib_path">Relevé d'Identité Bancaire (PDF)</label>
                    <input type="file" id="rib_path" name="rib_path" accept="application/pdf" />
                </div>
                <button type="submit" name="add_participant" class="btn btn-primary">Ajouter</button>
            </form>
        </section>

        <section class="list-section">
            <h2>Liste des Participants</h2>
            <table>
                <thead>
                    <tr>
                        <th>Matricule/IFU</th>
                        <th>Nom</th>
                        <th>Titre</th>
                        <th>Date de Naissance</th>
                        <th>Lieu de Naissance</th>
                        <th>Diplôme</th>
                        <th>Banque</th>
                        <th>Numéro de Compte</th>
                        <th>RIB</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($participants)): ?>
                        <?php foreach ($participants as $p): ?>
                            <tr>
                                <td><?= htmlspecialchars($p['matricule_ifu']) ?></td>
                                <td><?= htmlspecialchars($p['nom']) ?></td>
                                <td><?= htmlspecialchars($p['titre']) ?></td>
                                <td><?= htmlspecialchars(date('d/m/Y', strtotime($p['date_naissance']))) ?></td>
                                <td><?= htmlspecialchars($p['lieu_naissance']) ?></td>
                                <td><?= htmlspecialchars($p['diplome']) ?></td>
                                <td><?= htmlspecialchars($p['banque'] ?? '') ?></td>
                                <td><?= htmlspecialchars($p['numero_compte'] ?? '') ?></td>
                                <td>
                                    <?php if (!empty($p['rib_path'])): ?>
                                        <a href="<?= htmlspecialchars($p['rib_path']) ?>" download>Télécharger</a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="edit_participant.php?id=<?= $p['id'] ?>">Modifier</a>
                                    <a href="delete_participant.php?id=<?= $p['id'] ?>" onclick="return confirm('Voulez-vous vraiment supprimer ce participant ?');">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="10">Aucun participant trouvé.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    </div>
    <a href="../pages/dashboard.php" class="btn btn-outline-secondary mb-3">Retour au tableau de bord</a>
    <?php include '../includes/footer.php'; ?>
</body>
</html>