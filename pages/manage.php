<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: /plateforme_paiements/pages/login.php");
    exit();
}

$activites = [];
$participants = [];
$comptes = [];
$roles_activites = [];
$error = '';
$success = '';

try {
    $stmt = $pdo->query("SELECT id, nom FROM activites");
    $activites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT id, matricule_ifu, nom, niveau_etudes, date_naissance, lieu_naissance FROM participants");
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT cb.*, p.nom FROM comptes_bancaires cb JOIN participants p ON cb.participant_id = p.id");
    $comptes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT ra.*, a.nom AS activite_nom, p.nom AS participant_nom
        FROM roles_activites ra
        JOIN activites a ON ra.activite_id = a.id
        JOIN participants p ON ra.participant_id = p.id
    ");
    $roles_activites = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération des données : " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Ajout d'une activité
        if (isset($_POST['add_activite'])) {
            $nom = trim($_POST['nom'] ?? '');
            $periode_execution = $_POST['periode_execution'] ?? '';
            $centre = trim($_POST['centre'] ?? '');
            $note_generatrice = trim($_POST['note_generatrice'] ?? '');

            if ($nom && $periode_execution && $centre) {
                $stmt = $pdo->prepare("
                    INSERT INTO activites (nom, periode_execution, centre, note_generatrice)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$nom, $periode_execution, $centre, $note_generatrice ?: NULL]);
                $success = "Activité ajoutée avec succès.";
            } else {
                $error = "Les champs nom, date d'exécution et centre sont obligatoires.";
            }
        }

        // Ajout et association d'un participant
        if (isset($_POST['add_or_associate_participant'])) {
            $activite_id = $_POST['activite_id'] ?? '';
            $participant_id = $_POST['participant_id'] ?? '';
            $matricule_ifu = trim($_POST['matricule_ifu'] ?? '');
            $nom = trim($_POST['nom'] ?? '');
            $niveau_etudes = trim($_POST['niveau_etudes'] ?? '');
            $date_naissance = $_POST['date_naissance'] ?? '';
            $lieu_naissance = trim($_POST['lieu_naissance'] ?? '');
            $titre = trim($_POST['titre'] ?? '');
            $banque = trim($_POST['banque'] ?? '');
            $numero_compte = trim($_POST['numero_compte'] ?? '');
            $nombre_jours_copies = $_POST['nombre_jours_copies'] ?? 0;
            $taux_journalier_copie = $_POST['taux_journalier_copie'] ?? 0;
            $forfait = $_POST['forfait'] ?? 0;
            $nombre_jours_deplacement = $_POST['nombre_jours_deplacement'] ?? 0;
            $frais_deplacement_journalier = $_POST['frais_deplacement_journalier'] ?? 0;

            if (!$activite_id || !$titre) {
                $error = "L'activité et le titre du rôle sont obligatoires.";
            } else {
                if ($participant_id) {
                    $stmt = $pdo->prepare("
                        INSERT INTO roles_activites (
                            activite_id, participant_id, titre, nombre_jours_copies, 
                            taux_journalier_copie, forfait, nombre_jours_deplacement, 
                            frais_deplacement_journalier
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $activite_id, $participant_id, $titre, $nombre_jours_copies,
                        $taux_journalier_copie, $forfait, $nombre_jours_deplacement,
                        $frais_deplacement_journalier
                    ]);
                    $success = "Participant associé avec succès.";
                } else {
                    if ($matricule_ifu && $nom && $niveau_etudes && $date_naissance && $lieu_naissance && $banque && $numero_compte && isset($_FILES['rib_file']) && $_FILES['rib_file']['error'] == UPLOAD_ERR_OK) {
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM participants WHERE matricule_ifu = ?");
                        $stmt->execute([$matricule_ifu]);
                        if ($stmt->fetchColumn() > 0) {
                            $error = "Erreur : Le matricule/IFU '$matricule_ifu' existe déjà.";
                        } else {
                            // Insérer le participant
                            $stmt = $pdo->prepare("
                                INSERT INTO participants (
                                    matricule_ifu, nom, niveau_etudes, date_naissance, lieu_naissance
                                )
                                VALUES (?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $matricule_ifu, $nom, $niveau_etudes,
                                $date_naissance, $lieu_naissance
                            ]);
                            $new_participant_id = $pdo->lastInsertId();

                            // Gérer l'upload du RIB
                            $rib_path = '';
                            $allowed_types = ['application/pdf'];
                            if (in_array($_FILES['rib_file']['type'], $allowed_types) && $_FILES['rib_file']['size'] <= 5 * 1024 * 1024) {
                                $upload_dir = '../assets/uploads/ribs/';
                                if (!is_dir($upload_dir)) {
                                    mkdir($upload_dir, 0777, true);
                                }
                                $file_name = time() . '_' . basename($_FILES['rib_file']['name']);
                                $rib_path = 'assets/uploads/ribs/' . $file_name;
                                if (!move_uploaded_file($_FILES['rib_file']['tmp_name'], $upload_dir . $file_name)) {
                                    $error = "Erreur lors de l'upload du RIB.";
                                }
                            } else {
                                $error = "Le fichier RIB doit être un PDF de moins de 5 Mo.";
                            }

                            // Insérer le compte bancaire
                            if (!$error) {
                                $stmt = $pdo->prepare("
                                    INSERT INTO comptes_bancaires (participant_id, banque, numero_compte, rib_path)
                                    VALUES (?, ?, ?, ?)
                                ");
                                $stmt->execute([$new_participant_id, $banque, $numero_compte, $rib_path]);
                            }

                            if (!$error) {
                                // Associer le participant à l'activité
                                $stmt = $pdo->prepare("
                                    INSERT INTO roles_activites (
                                        activite_id, participant_id, titre, nombre_jours_copies, 
                                        taux_journalier_copie, forfait, nombre_jours_deplacement, 
                                        frais_deplacement_journalier
                                    )
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $activite_id, $new_participant_id, $titre, $nombre_jours_copies,
                                    $taux_journalier_copie, $forfait, $nombre_jours_deplacement,
                                    $frais_deplacement_journalier
                                ]);
                                $success = "Nouveau participant ajouté et associé avec succès.";
                            }
                        }
                    } else {
                        $error = "Tous les champs du nouveau participant (y compris les informations bancaires et le RIB) sont obligatoires.";
                    }
                }
            }
        }

        // Ajout d'un compte bancaire
        if (isset($_POST['add_compte'])) {
            $participant_id = $_POST['participant_id'] ?? '';
            $banque = trim($_POST['banque'] ?? '');
            $numero_compte = trim($_POST['numero_compte'] ?? '');
            $rib_path = '';

            if ($participant_id && $banque && $numero_compte) {
                if (isset($_FILES['rib_file']) && $_FILES['rib_file']['error'] == UPLOAD_ERR_OK) {
                    $allowed_types = ['application/pdf'];
                    if (in_array($_FILES['rib_file']['type'], $allowed_types) && $_FILES['rib_file']['size'] <= 5 * 1024 * 1024) {
                        $upload_dir = '../assets/uploads/ribs/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        $file_name = time() . '_' . basename($_FILES['rib_file']['name']);
                        $rib_path = 'assets/uploads/ribs/' . $file_name;
                        if (!move_uploaded_file($_FILES['rib_file']['tmp_name'], $upload_dir . $file_name)) {
                            $error = "Erreur lors de l'upload du RIB.";
                        }
                    } else {
                        $error = "Le fichier RIB doit être un PDF de moins de 5 Mo.";
                    }
                }

                if (!$error) {
                    $stmt = $pdo->prepare("
                        INSERT INTO comptes_bancaires (participant_id, banque, numero_compte, rib_path)
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->execute([$participant_id, $banque, $numero_compte, $rib_path ?: NULL]);
                    $success = "Compte bancaire ajouté avec succès.";
                }
            } else {
                $error = "Tous les champs du compte bancaire sont obligatoires.";
            }
        }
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
    <title>Gestion des Données</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/plateforme_paiements/assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <div class="container">
        <h1 class="mb-4">Gestion des Données</h1>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <div class="mb-4">
           <!--  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addActiviteModal">Ajouter Activité</button> -->
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addParticipantModal">Ajouter/Associer Participant</button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCompteModal">Ajouter Compte Bancaire</button>
            <a href="/plateforme_paiements/pages/search.php" class="btn btn-secondary">Rechercher Participant</a>
        </div>

    

        <!-- Modal Participant -->
        <div class="modal fade" id="addParticipantModal" tabindex="-1" aria-labelledby="addParticipantModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addParticipantModalLabel">Ajouter/Associer Participant</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="add_or_associate_participant" value="1">
                            <div class="mb-3">
                                <label for="activite_id" class="form-label">Activité</label>
                                <select class="form-select" id="activite_id" name="activite_id" required>
                                    <option value="">Choisir une activité</option>
                                    <?php foreach ($activites as $activite): ?>
                                        <option value="<?php echo $activite['id']; ?>">
                                            <?php echo htmlspecialchars($activite['nom']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="participant_id" class="form-label">Participant Existant (facultatif)</label>
                                <select class="form-select" id="participant_id" name="participant_id">
                                    <option value="">Choisir un participant</option>
                                    <?php foreach ($participants as $participant): ?>
                                        <option value="<?php echo $participant['id']; ?>">
                                            <?php echo htmlspecialchars($participant['nom'] . ' (' . $participant['matricule_ifu'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <h6>Ou Nouveau Participant</h6>
                                <label for="matricule_ifu" class="form-label">Matricule/IFU</label>
                                <input type="text" class="form-control" id="matricule_ifu" name="matricule_ifu" required>
                            </div>
                            <div class="mb-3">
                                <label for="nom" class="form-label">Nom</label>
                                <input type="text" class="form-control" id="nom" name="nom" required>
                            </div>
                            <div class="mb-3">
                                <label for="niveau_etudes" class="form-label">Diplôme le plus élevé</label>
                                <select class="form-select" id="niveau_etudes" name="niveau_etudes" required>
                                    <option value="">Choisir un diplôme</option>
                                    <option value="Baccalauréat">Baccalauréat</option>
                                    <option value="Licence">Licence</option>
                                    <option value="Master">Master</option>
                                    <option value="Doctorat">Doctorat</option>
                                    <option value="Autre">Autre</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="date_naissance" class="form-label">Date de Naissance</label>
                                <input type="date" class="form-control" id="date_naissance" name="date_naissance" required>
                            </div>
                            <div class="mb-3">
                                <label for="lieu_naissance" class="form-label">Lieu de Naissance</label>
                                <input type="text" class="form-control" id="lieu_naissance" name="lieu_naissance" required>
                            </div>
                            <div class="mb-3">
                                <label for="banque" class="form-label">Banque</label>
                                <input type="text" class="form-control" id="banque" name="banque" required>
                            </div>
                            <div class="mb-3">
                                <label for="numero_compte" class="form-label">Numéro de Compte</label>
                                <input type="text" class="form-control" id="numero_compte" name="numero_compte" required>
                            </div>
                            <div class="mb-3">
                                <label for="rib_file" class="form-label">RIB (PDF)</span></label>
                                <input type="file" class="form-control" id="rib_file" name="rib_file" accept=".pdf" required>
                            </div>
                            <div class="mb-3">
                                <label for="titre" class="form-label">Titre du Rôle</label>
                                <input type="text" class="form-control" id="titre" name="titre" required>
                            </div>
                            <div class="mb-3">
                                <label for="nombre_jours_copies" class="form-label">Nombre de Jours/Copies</label>
                                <input type="number" class="form-control" id="nombre_jours_copies" name="nombre_jours_copies" value="0">
                            </div>
                            <div class="mb-3">
                                <label for="taux_journalier_copie" class="form-label">Taux Journalier/Copie</label>
                                <input type="number" step="0.01" class="form-control" id="taux_journalier_copie" name="taux_journalier_copie" value="0">
                            </div>
                            <div class="mb-3">
                                <label for="forfait" class="form-label">Indemnités Forfaitaires</label>
                                <input type="number" step="0.01" class="form-control" id="forfait" name="forfait" value="0">
                            </div>
                            <div class="mb-3">
                                <label for="nombre_jours_deplacement" class="form-label">Nombre de Jours Déplacement</label>
                                <input type="number" class="form-control" id="nombre_jours_deplacement" name="nombre_jours_deplacement" value="0">
                            </div>
                            <div class="mb-3">
                                <label for="frais_deplacement_journalier" class="form-label">Frais de Déplacement Journalier</label>
                                <input type="number" step="0.01" class="form-control" id="frais_deplacement_journalier" name="frais_deplacement_journalier" value="0">
                            </div>
                            <button type="submit" class="btn btn-primary">Ajouter/Associer</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Compte Bancaire -->
        <div class="modal fade" id="addCompteModal" tabindex="-1" aria-labelledby="addCompteModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addCompteModalLabel">Ajouter un Compte Bancaire</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="add_compte" value="1">
                            <div class="mb-3">
                                <label for="participant_id" class="form-label">Participant</label>
                                <select class="form-select" id="participant_id" name="participant_id" required>
                                    <option value="">Choisir un participant</option>
                                    <?php foreach ($participants as $participant): ?>
                                        <option value="<?php echo $participant['id']; ?>">
                                            <?php echo htmlspecialchars($participant['nom'] . ' (' . $participant['matricule_ifu'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="banque" class="form-label">Banque</label>
                                <input type="text" class="form-control" id="banque" name="banque" required>
                            </div>
                            <div class="mb-3">
                                <label for="numero_compte" class="form-label">Numéro de Compte</label>
                                <input type="text" 'class="form-control" id="numero_compte" name="numero_compte" required>
                            </div>
                            <div class="mb-3">
                                <label for="rib_file" class="form-label">RIB (PDF)</label>
                                <input type="file" class="form-control" id="rib_file" name="rib_file" accept=".pdf">
                            </div>
                            <button type="submit" class="btn btn-primary">Ajouter</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h2>Activités</h2>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Date d'exécution</th>
                    <th>Centre</th>
                    <th>Note Génératrice</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($activites as $activite): ?>
                    <?php
                    $stmt = $pdo->prepare("SELECT * FROM activites WHERE id = ?");
                    $stmt->execute([$activite['id']]);
                    $act = $stmt->fetch(PDO::FETCH_ASSOC);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($act['nom'])?></td>
                        <td><?php echo htmlspecialchars($act['periode_execution'])?></td>
                        <td><?php echo htmlspecialchars($act['centre'])?></td>
                        <td><?php echo htmlspecialchars($act['note_generatrice'] ?? '')?>-'></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Participants par Activité</h2>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Activité</th>
                    <th>Participant</th>
                    <th>Titre du Rôle</th>
                    <th>Jours/Copies</th>
                    <th>Taux Journalier</th>
                    <th>Forfait</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roles_activites as $role): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($role['activite_nom']); ?></td>
                        <td><?php echo htmlspecialchars($role['participant_nom']); ?></td>
                        <td><?php echo htmlspecialchars($role['titre']); ?></td>
                        <td><?php echo htmlspecialchars($role['nombre_jours_copies']); ?></td>
                        <td><?php echo htmlspecialchars($role['taux_journalier_copie']); ?></td>
                        <td><?php echo htmlspecialchars($role['forfait']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Participants</h2>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Matricule/IFU</th>
                    <th>Nom</th>
                    <th>Diplô</th>
                    <th>Date de Naissance</th>
                    <th>Lieu de Naissance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($participants as $participant): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($participant['matricule_ifu']); ?></td>
                        <td><?php echo htmlspecialchars($participant['nom']); ?></td>
                        <td><?php echo htmlspecialchars($participant['niveau_etudes'] ?? 'Non spécifié'); ?></td>
                        <td><?php echo htmlspecialchars($participant['date_naissance']); ?></td>
                        <td><?php echo htmlspecialchars($participant['lieu_naissance']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Comptes bancaires</h2>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Participant</th>
                    <th>Banque</th>
                    <th>Numéro de Compte</th>
                    <th>RIB</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($comptes as $compte): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($compte['nom']); ?></td>
                        <td><?php echo htmlspecialchars($compte['banque']); ?></td>
                        <td><?php echo htmlspecialchars($compte['numero_compte']); ?></td>
                        <td>
                            <?php
                            if ($compte['rib_path']) {
                                $rib_path = trim($compte['rib_path'], '/');
                                if (strpos($rib_path, 'assets/uploads/ribs/') !== 0) {
                                    $rib_path = 'assets/uploads/ribs/' . basename($rib_path);
                                }
                                $file_path = $_SERVER['DOCUMENT_ROOT'] . '/plateforme_paiements/' . $rib_path;
                                if (file_exists($file_path)) {
                                    ?>
                                    <a href="/plateforme_paiements/<?php echo htmlspecialchars($rib_path); ?>" target="_blank" class="btn btn-sm btn-outline-primary">Télécharger</a>
                                    <?php
                                } else {
                                    if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == 1) {
                                        echo "Fichier introuvable : " . htmlspecialchars($file_path);
                                    } else {
                                        echo "Fichier non disponible";
                                    }
                                }
                            } else {
                                echo "Non fourni";
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <a href="../pages/dashboard.php" class="btn btn-outline-secondary mb-3">Retour au tableau de bord</a>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelector('#addParticipantModal form').addEventListener('submit', function(e) {
            const ribFile = document.getElementById('rib_file').files[0];
            if (ribFile && ribFile.type !== 'application/pdf') {
                e.preventDefault();
                alert('Le fichier RIB doit être un PDF.');
            }
        });
    </script>
    <?php include '../includes/footer.php'; ?>
</body>
</html>