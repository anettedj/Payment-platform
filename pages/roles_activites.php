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
$search_results = [];
$error = '';
$success = '';

try {
    $stmt = $pdo->query("SELECT id, nom FROM activites");
    $activites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT id, matricule_ifu, diplome FROM participants");
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT cb.*, p.diplome FROM comptes_bancaires cb JOIN participants p ON cb.participant_id = p.id");
    $comptes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération des données : " . $e->getMessage();
}

// Traitement des formulaires
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Ajout d'une activité
        if (isset($_POST['add_activite'])) {
            $nom = $_POST['nom'] ?? '';
            $periode_execution = $_POST['periode_execution'] ?? '';
            $centre = $_POST['centre'] ?? '';
            $note_generatrice = $_POST['note_generatrice'] ?? '';
            $responsable_titre = $_POST['responsable_titre'] ?? '';
            $organisateur_titre = $_POST['organisateur_titre'] ?? '';
            $financier_titre = $_POST['financier_titre'] ?? '';
            $description = $_POST['description'] ?? '';

            $stmt = $pdo->prepare("
                INSERT INTO activites (nom, periode_execution, centre, note_generatrice, responsable_titre, organisateur_titre, financier_titre, description)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$nom, $periode_execution, $centre, $note_generatrice, $responsable_titre, $organisateur_titre, $financier_titre, $description]);
            $success = "Activité ajoutée avec succès.";
        }

        // Ajout et/ou association d'un participant
        if (isset($_POST['add_or_associate_participant'])) {
            $activite_id = $_POST['activite_id'] ?? '';
            $participant_id = $_POST['participant_id'] ?? '';
            $matricule_ifu = $_POST['matricule_ifu'] ?? '';
            $diplome = $_POST['diplome'] ?? '';
            $date_naissance = $_POST['date_naissance'] ?? '';
            $lieu_naissance = $_POST['lieu_naissance'] ?? '';
            $titre = $_POST['titre'] ?? '';
            $nombre_jours_copies = $_POST['nombre_jours_copies'] ?? 0;
            $taux_journalier_copie = $_POST['taux_journalier_copie'] ?? 0;
            $forfait = $_POST['forfait'] ?? 0;
            $nombre_jours_deplacement = $_POST['nombre_jours_deplacement'] ?? 0;
            $frais_deplacement_journalier = $_POST['frais_deplacement_journalier'] ?? 0;

            // Si un participant existant est sélectionné
            if ($participant_id) {
                // Associer directement
                $stmt = $pdo->prepare("
                    INSERT INTO roles_activites (activite_id, participant_id, titre, nombre_jours_copies, taux_journalier_copie, forfait, nombre_jours_deplacement, frais_deplacement_journalier)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$activite_id, $participant_id, $titre, $nombre_jours_copies, $taux_journalier_copie, $forfait, $nombre_jours_deplacement, $frais_deplacement_journalier]);
                $success = "Participant associé à l'activité avec succès.";
            } else {
                // Ajouter un nouveau participant
                if ($matricule_ifu && $diplome) {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM participants WHERE matricule_ifu = ?");
                    $stmt->execute([$matricule_ifu]);
                    if ($stmt->fetchColumn() > 0) {
                        $error = "Erreur : Le matricule/IFU '$matricule_ifu' existe déjà.";
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO participants (matricule_ifu, diplome, date_naissance, lieu_naissance)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->execute([$matricule_ifu, $diplome, $date_naissance, $lieu_naissance]);
                        $new_participant_id = $pdo->lastInsertId();

                        // Associer à l'activité
                        $stmt = $pdo->prepare("
                            INSERT INTO roles_activites (activite_id, participant_id, titre, nombre_jours_copies, taux_journalier_copie, forfait, nombre_jours_deplacement, frais_deplacement_journalier)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$activite_id, $new_participant_id, $titre, $nombre_jours_copies, $taux_journalier_copie, $forfait, $nombre_jours_deplacement, $frais_deplacement_journalier]);
                        $success = "Nouveau participant ajouté et associé à l'activité avec succès.";
                    }
                } else {
                    $error = "Veuillez sélectionner un participant existant ou remplir les champs pour un nouveau participant.";
                }
            }
        }

        // Ajout d'un compte bancaire
        if (isset($_POST['add_compte'])) {
            $participant_id = $_POST['participant_id'] ?? '';
            $banque = $_POST['banque'] ?? '';
            $numero_compte = $_POST['numero_compte'] ?? '';
            $rib_path = '';

            if (isset($_FILES['rib_file']) && $_FILES['rib_file']['error'] == UPLOAD_ERR_OK) {
                $upload_dir = '../assets/uploads/ribs/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $rib_path = $upload_dir . basename($_FILES['rib_file']['name']);
                move_uploaded_file($_FILES['rib_file']['tmp_name'], $rib_path);
            }

            $stmt = $pdo->prepare("
                INSERT INTO comptes_bancaires (participant_id, banque, numero_compte, rib_path)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$participant_id, $banque, $numero_compte, $rib_path]);
            $success = "Compte bancaire ajouté avec succès.";
        }

        // Recherche de participants
        if (isset($_POST['search_participant'])) {
            $search_term = trim($_POST['search_term'] ?? '');
            if (!empty($search_term)) {
                $stmt = $pdo->prepare("
                    SELECT p.*, GROUP_CONCAT(cb.banque, ':', cb.numero_compte, ':', cb.rib_path SEPARATOR '|') AS comptes
                    FROM participants p
                    LEFT JOIN comptes_bancaires cb ON p.id = cb.participant_id
                    WHERE p.matricule_ifu LIKE ? OR p.diplome LIKE ?
                    GROUP BY p.id
                ");
                $search_pattern = "%$search_term%";
                $stmt->execute([$search_pattern, $search_pattern]);
                $search_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $error = "Veuillez entrer un terme de recherche.";
            }
        }
    } catch (PDOException $e) {
        $error = "Erreur lors de l'ajout : " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Rôles et Activités</title>
    <link rel="stylesheet" href="/plateforme_paiements/assets/css/styles.css">
    <style>
        .form-section { margin-bottom: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; }
        .error { color: red; }
        .success { color: green; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #003366; color: white; }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <section class="form-section">
        <h2>Ajouter une Activité</h2>
        <?php if ($error): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if ($success): ?>
            <p class="success"><?php echo htmlspecialchars($success); ?></p>
        <?php endif; ?>
        <form method="POST">
            <input type="hidden" name="add_activite" value="1">
            <div class="form-group">
                <label for="nom">Nom</label>
                <input type="text" id="nom" name="nom" required>
            </div>
            <div class="form-group">
                <label for="periode_execution">Période d'exécution</label>
                <input type="text" id="periode_execution" name="periode_execution" required>
            </div>
            <div class="form-group">
                <label for="centre">Centre</label>
                <input type="text" id="centre" name="centre" required>
            </div>
            <div class="form-group">
                <label for="note_generatrice">Note Génératrice</label>
                <input type="text" id="note_generatrice" name="note_generatrice" required>
            </div>
            <div class="form-group">
                <label for="responsable_titre">Responsable</label>
                <input type="text" id="responsable_titre" name="responsable_titre" required>
            </div>
            <div class="form-group">
                <label for="organisateur_titre">Organisateur</label>
                <input type="text" id="organisateur_titre" name="organisateur_titre" required>
            </div>
            <div class="form-group">
                <label for="financier_titre">Financier</label>
                <input type="text" id="financier_titre" name="financier_titre" required>
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Ajouter Activité</button>
        </form>
    </section>

    <section class="form-section">
        <h2>Ajouter ou Associer un Participant à une Activité</h2>
        <p>Sélectionnez un participant existant ou ajoutez un nouveau participant, puis associez-le à une activité.</p>
        <form method="POST">
            <input type="hidden" name="add_or_associate_participant" value="1">
            <div class="form-group">
                <label for="activite_id">Activité</label>
                <select id="activite_id" name="activite_id" class="activity-select" required>
                    <option value="">Choisir une activité</option>
                    <?php foreach ($activites as $activite): ?>
                        <option value="<?php echo $activite['id']; ?>">
                            <?php echo htmlspecialchars($activite['nom']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="participant_id">Participant Existant (facultatif)</label>
                <select id="participant_id" name="participant_id" class="participant-select">
                    <option value="">Choisir un participant existant</option>
                    <?php foreach ($participants as $participant): ?>
                        <option value="<?php echo $participant['id']; ?>">
                            <?php echo htmlspecialchars($participant['diplome'] . ' (' . $participant['matricule_ifu'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <h3>Ou Ajouter un Nouveau Participant</h3>
                <label for="matricule_ifu">Matricule/IFU</label>
                <input type="text" id="matricule_ifu" name="matricule_ifu">
            </div>
            <div class="form-group">
                <label for="diplome">Diplôme/Nom</label>
                <input type="text" id="diplome" name="diplome">
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de Naissance</label>
                <input type="date" id="date_naissance" name="date_naissance">
            </div>
            <div class="form-group">
                <label for="lieu_naissance">Lieu de Naissance</label>
                <input type="text" id="lieu_naissance" name="lieu_naissance">
            </div>
            <div class="form-group">
                <label for="titre">Titre du Rôle</label>
                <input type="text" id="titre" name="titre" required>
            </div>
            <div class="form-group">
                <label for="nombre_jours_copies">Nombre de Jours/Copies</label>
                <input type="number" id="nombre_jours_copies" name="nombre_jours_copies" required>
            </div>
            <div class="form-group">
                <label for="taux_journalier_copie">Taux Journalier/Copie</label>
                <input type="number" id="taux_journalier_copie" name="taux_journalier_copie" required>
            </div>
            <div class="form-group">
                <label for="forfait">Indemnités Forfaitaires</label>
                <input type="number" id="forfait" name="forfait" required>
            </div>
            <div class="form-group">
                <label for="nombre_jours_deplacement">Nombre de Jours Déplacement</label>
                <input type="number" id="nombre_jours_deplacement" name="nombre_jours_deplacement" required>
            </div>
            <div class="form-group">
                <label for="frais_deplacement_journalier">Frais de Déplacement Journalier</label>
                <input type="number" id="frais_deplacement_journalier" name="frais_deplacement_journalier" required>
            </div>
            <button type="submit" class="btn btn-primary">Ajouter/Associer Participant</button>
        </form>
    </section>

    <section class="form-section">
        <h2>Ajouter un Compte Bancaire</h2>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="add_compte" value="1">
            <div class="form-group">
                <label for="participant_id">Participant</label>
                <select id="participant_id" name="participant_id" class="participant-select" required>
                    <option value="">Choisir un participant</option>
                    <?php foreach ($participants as $participant): ?>
                        <option value="<?php echo $participant['id']; ?>">
                            <?php echo htmlspecialchars($participant['diplome'] . ' (' . $participant['matricule_ifu'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="banque">Banque</label>
                <input type="text" id="banque" name="banque" required>
            </div>
            <div class="form-group">
                <label for="numero_compte">Numéro de Compte</label>
                <input type="text" id="numero_compte" name="numero_compte" required>
            </div>
            <div class="form-group">
                <label for="rib_file">RIB (PDF)</label>
                <input type="file" id="rib_file" name="rib_file" accept=".pdf">
            </div>
            <button type="submit" class="btn btn-primary">Ajouter Compte</button>
        </form>
    </section>

    <section class="form-section">
        <h2>Rechercher un Participant</h2>
        <form method="POST">
            <input type="hidden" name="search_participant" value="1">
            <div class="form-group">
                <label for="search_term">Matricule/IFU ou Nom</label>
                <input type="text" id="search_term" name="search_term" placeholder="Entrez matricule ou nom">
            </div>
            <button type="submit" class="btn btn-primary">Rechercher</button>
        </form>
        <?php if (!empty($search_results)): ?>
            <h3>Résultats de la recherche</h3>
            <table>
                <tr><th>Matricule/IFU</th><th>Nom</th><th>Date de Naissance</th><th>Lieu de Naissance</th><th>Comptes Bancaires</th></tr>
                <?php foreach ($search_results as $result): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($result['matricule_ifu'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($result['diplome'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($result['date_naissance'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($result['lieu_naissance'] ?? 'N/A'); ?></td>
                        <td>
                            <?php
                            if ($result['comptes']) {
                                $comptes = explode('|', $result['comptes']);
                                foreach ($comptes as $compte) {
                                    list($banque, $numero, $rib_path) = explode(':', $compte);
                                    echo htmlspecialchars("$banque ($numero)");
                                    if ($rib_path) {
                                        echo " <a href='/plateforme_paiements/$rib_path' target='_blank'>Télécharger RIB</a>";
                                    }
                                    echo "<br>";
                                }
                            } else {
                                echo "Aucun compte";
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php elseif (isset($_POST['search_participant']) && empty($search_results)): ?>
            <p>Aucun participant trouvé.</p>
        <?php endif; ?>
    </section>

    <section class="list-section">
        <h2>Liste des Activités</h2>
        <table>
            <tr><th>Nom</th><th>Période</th><th>Centre</th><th>Note Génératrice</th><th>Responsable</th><th>Organisateur</th><th>Financier</th></tr>
            <?php foreach ($activites as $activite): ?>
                <?php
                $stmt = $pdo->prepare("SELECT * FROM activites WHERE id = ?");
                $stmt->execute([$activite['id']]);
                $act = $stmt->fetch(PDO::FETCH_ASSOC);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($act['nom']); ?></td>
                    <td><?php echo htmlspecialchars($act['periode_execution']); ?></td>
                    <td><?php echo htmlspecialchars($act['centre']); ?></td>
                    <td><?php echo htmlspecialchars($act['note_generatrice']); ?></td>
                    <td><?php echo htmlspecialchars($act['responsable_titre'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($act['organisateur_titre'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($act['financier_titre'] ?? 'N/A'); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </section>

    <section class="list-section">
        <h2>Liste des Participants</h2>
        <table>
            <tr><th>Matricule/IFU</th><th>Nom</th><th>Date de Naissance</th><th>Lieu de Naissance</th></tr>
            <?php foreach ($participants as $participant): ?>
                <tr>
                    <td><?php echo htmlspecialchars($participant['matricule_ifu']); ?></td>
                    <td><?php echo htmlspecialchars($participant['diplome']); ?></td>
                    <td><?php echo htmlspecialchars($participant['date_naissance'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($participant['lieu_naissance'] ?? 'N/A'); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </section>

    <section class="list-section">
        <h2>Liste des Comptes Bancaires</h2>
        <table>
            <tr><th>Participant</th><th>Banque</th><th>Numéro de Compte</th><th>RIB</th></tr>
            <?php foreach ($comptes as $compte): ?>
                <tr>
                    <td><?php echo htmlspecialchars($compte['diplome']); ?></td>
                    <td><?php echo htmlspecialchars($compte['banque']); ?></td>
                    <td><?php echo htmlspecialchars($compte['numero_compte']); ?></td>
                    <td>
                        <?php if ($compte['rib_path']): ?>
                            <a href="/plateforme_paiements/<?php echo htmlspecialchars($compte['rib_path']); ?>" target="_blank">Télécharger</a>
                        <?php else: ?>
                            Non fourni
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </section>

    <?php include '../includes/footer.php'; ?>
</body>
</html>