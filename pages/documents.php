<?php
session_start();
include '../includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: /plateforme_paiements/pages/login.php");
    exit();
}

$activites = [];
$selected_activite = null;
$participants = [];
$comptes = [];
$error = '';

try {
    $stmt = $pdo->query("SELECT id, nom FROM activites");
    $activites = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erreur lors de la récupération des activités : " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['activite_id'])) {
    $activite_id = intval($_POST['activite_id']);
    try {
        $stmt = $pdo->prepare("
            SELECT a.*, GROUP_CONCAT(ra.participant_id) AS participant_ids
            FROM activites a
            LEFT JOIN roles_activites ra ON a.id = ra.activite_id
            WHERE a.id = ?
            GROUP BY a.id
        ");
        $stmt->execute([$activite_id]);
        $selected_activite = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($selected_activite && $selected_activite['participant_ids']) {
            $participant_ids = explode(',', $selected_activite['participant_ids']);
            $stmt = $pdo->prepare("
                SELECT p.*, ra.titre, ra.nombre_jours_copies, ra.taux_journalier_copie, 
                       ra.forfait, ra.nombre_jours_deplacement, ra.frais_deplacement_journalier
                FROM participants p
                JOIN roles_activites ra ON p.id = ra.participant_id
                WHERE p.id IN (" . implode(',', array_fill(0, count($participant_ids), '?')) . ")
                AND ra.activite_id = ?
            ");
            $stmt->execute(array_merge($participant_ids, [$activite_id]));
            $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($participants) {
                $stmt = $pdo->prepare("
                    SELECT cb.*, p.id AS participant_id, p.nom
                    FROM comptes_bancaires cb
                    JOIN participants p ON cb.participant_id = p.id
                    WHERE p.id IN (" . implode(',', array_fill(0, count($participant_ids), '?')) . ")
                ");
                $stmt->execute($participant_ids);
                $comptes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } catch (PDOException $e) {
        $error = "Erreur lors de la récupération des données : " . $e->getMessage();
    }
}

function getComptePrincipal($participant_id, $comptes) {
    foreach ($comptes as $compte) {
        if ($compte['participant_id'] == $participant_id) {
            return $compte;
        }
    }
    return null;
}

function numberToWords($number) {
    $units = ['', 'UN', 'DEUX', 'TROIS', 'QUATRE', 'CINQ', 'SIX', 'SEPT', 'HUIT', 'NEUF'];
    $teens = ['DIX', 'ONZE', 'DOUZE', 'TREIZE', 'QUATORZE', 'QUINZE', 'SEIZE', 'DIX-SEPT', 'DIX-HUIT', 'DIX-NEUF'];
    $tens = ['', '', 'VINGT', 'TRENTE', 'QUARANTE', 'CINQUANTE', 'SOIXANTE', 'SOIXANTE-DIX', 'QUATRE-VINGT', 'QUATRE-VINGT-DIX'];
    $thousands = ['', 'MILLE', 'MILLION', 'MILLIARD'];

    if ($number == 0) return 'ZÉRO';

    $parts = [];
    $chunkCount = 0;

    while ($number > 0) {
        $chunk = $number % 1000;
        $number = (int)($number / 1000);

        if ($chunk == 0) {
            $chunkCount++;
            continue;
        }

        $chunkText = '';
        $hundreds = (int)($chunk / 100);
        $chunk = $chunk % 100;

        if ($hundreds > 0) {
            if ($hundreds == 1) {
                $chunkText .= 'CENT ';
            } else {
                $chunkText .= $units[$hundreds] . ' CENT ';
            }
        }

        if ($chunk < 10) {
            $chunkText .= $units[$chunk];
        } elseif ($chunk < 20) {
            $chunkText .= $teens[$chunk - 10];
        } else {
            $ten = (int)($chunk / 10);
            $unit = $chunk % 10;
            if ($ten == 7 || $ten == 9) {
                $chunkText .= $tens[$ten - 1] . '-' . $teens[$unit];
            } else {
                $chunkText .= $tens[$ten];
                if ($unit > 0) {
                    $chunkText .= '-' . $units[$unit];
                }
            }
        }

        if ($chunkText != '' && $chunkCount > 0) {
            $chunkText .= ' ' . $thousands[$chunkCount];
        }

        $parts[] = trim($chunkText);
        $chunkCount++;
    }

    return implode(' ', array_reverse($parts));
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/plateforme_paiements/assets/css/styles.css?v=<?php echo time(); ?>">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.9.3/html2pdf.bundle.min.js"></script>
</head>
<body class="documents-page">
    <?php include '../includes/header.php'; ?>

    <div class="container mt-4">
        <h1 class="mb-4 no-print">Générer les Documents</h1>
        <?php if ($error): ?>
            <div class="alert alert-danger no-print"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="mb-4 form-section no-print">
            <div class="mb-3">
                <label for="activite_id" class="form-label">Sélectionner une Activité</label>
                <select class="form-select activity-select" id="activite_id" name="activite_id" required>
                    <option value="">Choisir une activité</option>
                    <?php foreach ($activites as $activite): ?>
                        <option value="<?php echo $activite['id']; ?>" <?php echo $selected_activite && $selected_activite['id'] == $activite['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($activite['nom']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary document-button"><span>Afficher Documents</span></button>
            <?php if ($selected_activite): ?>
                <button type="button" class="btn btn-success document-button no-print" onclick="downloadAllDocuments()"><span>Télécharger PDF</span></button>
            <?php endif; ?>
        </form>

        <?php if ($selected_activite): ?>
            <?php if (empty($participants)): ?>
                <div class="alert alert-warning no-print">Aucun participant associé à cette activité. Ajoutez des rôles dans <a href="/plateforme_paiements/pages/manage.php">Gestion des Données</a>.</div>
            <?php else: ?>
                <?php
                $reference = htmlspecialchars($selected_activite['note_generatrice'] ?? 'NS N°0416/GHIC/DC/SGM/DPAF/DEC/SAFM/SIS/SEMC/SA DU 24 AOÛT 2023');
                $date = date('d F Y', strtotime($selected_activite['periode_execution'] ?? '2023-12-26'));
                $day = strtoupper(date('l', strtotime($selected_activite['periode_execution'] ?? '2023-12-26')));
                $day_fr = ['MONDAY' => 'LUNDI', 'TUESDAY' => 'MARDI', 'WEDNESDAY' => 'MERCREDI', 'THURSDAY' => 'JEUDI', 'FRIDAY' => 'VENDREDI', 'SATURDAY' => 'SAMEDI', 'SUNDAY' => 'DIMANCHE'];
                $date_full = "COTONOU, LE {$day_fr[$day]} " . strtoupper(strftime('%d %B %Y', strtotime($selected_activite['periode_execution'] ?? '2023-12-26')));
                $centre = 'COURS SECONDAIRE NOTRE-DAME DES APÔTRES / COTONOU';
                $full_reference = 'NS N°0416/GHIC/DC/SGM/DPAF/DEC/SAFM/SIS/SEMC/SA DU 24 AOÛT 2023 PORTANT CONSTITUTION DES COMMISSIONS CHARGÉES DE SUPERVISER LE DÉROULEMENT DES ÉPREUVES ÉCRITES DE ...';
                ?>

                <!-- Note de Service -->
                <div class="document-section page-break" id="note-service">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>NOTE DE SERVICE</h4>
                            <p class="header-subtitle">PORTANT CONSTITUTION DES MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="10%">N°</th>
                                <th width="30%">NOM ET PRENOMS</th>
                                <th width="20%">QUALITE</th>
                                <th width="20%">BANQUE</th>
                                <th width="20%">NUMÉRO DE COMPTE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($participants as $index => $p): ?>
                                <?php $compte = getComptePrincipal($p['id'], $comptes); ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                    <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                    <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="signatures text-end">LE CMAP<br>Signataire 1</div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>

                <!-- Attestation Collective -->
                <div class="document-section page-break" id="attestation-collective">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ATTESTATION COLLECTIVE DE TRAVAIL</h4>
                            <p class="header-subtitle">DES MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="10%">N°</th>
                                <th width="30%">NOM ET PRENOMS</th>
                                <th width="20%">QUALITE</th>
                                <th width="20%">BANQUE</th>
                                <th width="20%">NUMÉRO DE COMPTE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($participants as $index => $p): ?>
                                <?php $compte = getComptePrincipal($p['id'], $comptes); ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                    <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                    <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="signatures row">
                        <div class="col-6 text-start">LE CCOM<br>Signataire 1</div>
                        <div class="col-6 text-end">LE CMAP<br>Signataire 2</div>
                    </div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>

                <!-- État de Paiement CDNA -->
                <div class="document-section page-break" id="etat-paiement-cdna">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ÉTAT DE PAIEMENT N°</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES D’ENCADREMENT DANS LE CADRE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <?php
                    $items_per_page = 20;
                    $total_general = 0;
                    $previous_total = 0;
                    $pages = array_chunk($participants, $items_per_page);

                    foreach ($pages as $page_index => $page_participants):
                        if ($page_index > 0): ?>
                            <div class="document-section page-break">
                                <div class="document-header row">
                                    <div class="col-6 header-left">
                                        <p>RÉPUBLIQUE DU BÉNIN</p>
                                        <p class="asterisks">********</p>
                                        <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                                        <p class="asterisks">********</p>
                                        <p>DIRECTION DES PROGRAMMES</p>
                                        <p class="asterisks">********</p>
                                        <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                                        <p class="asterisks">********</p>
                                    </div>
                                    <div class="col-6 header-right">
                                        <p><?php echo $date_full; ?></p>
                                        <h4>ÉTAT DE PAIEMENT N° (SUITE)</h4>
                                        <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES D’ENCADREMENT DANS LE CADRE...</p>
                                        <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                                        <p class="header-centre"><?php echo $centre; ?></p>
                                        <p class="header-full-reference"><?php echo $full_reference; ?></p>
                                    </div>
                                </div>
                        <?php endif; ?>
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th width="10%">N° D'ordre</th>
                                    <th width="20%">NOM & PRENOMS</th>
                                    <th width="15%">QUALITE</th>
                                    <th width="10%">TAUX / JOUR</th>
                                    <th width="10%">NBRE DE JOURS</th>
                                    <th width="15%">INDEMNITE FORFAITAIRE</th>
                                    <th width="10%">MONTANT</th>
                                    <th width="10%">BANQUE</th>
                                    <th width="10%">RIB</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($page_index > 0): ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="6">REPORT</td>
                                        <td><?php echo $previous_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                                <?php
                                $page_total = 0;
                                foreach ($page_participants as $index => $p):
                                    $taux = $p['taux_journalier_copie'] ?? 0;
                                    $jours = $p['nombre_jours_copies'] ?? 0;
                                    $forfait = $p['forfait'] ?? 0;
                                    $deplacement = ($p['frais_deplacement_journalier'] ?? 0) * ($p['nombre_jours_deplacement'] ?? 0);
                                    $montant = ($taux * $jours) + $forfait + $deplacement;
                                    $page_total += $montant;
                                    $total_general += $montant;
                                    $compte = getComptePrincipal($p['id'], $comptes);
                                ?>
                                    <tr>
                                        <td><?php echo ($page_index * $items_per_page + $index + 1); ?></td>
                                        <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                        <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                        <td><?php echo $taux; ?></td>
                                        <td><?php echo $jours; ?></td>
                                        <td><?php echo $forfait; ?></td>
                                        <td><?php echo $montant; ?></td>
                                        <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($page_index < count($pages) - 1): ?>
                                    <tr class="report-row">
                                        <td colspan="6">A REPORTER</td>
                                        <td><?php echo $previous_total + $page_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php else: ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="6">TOTAL</td>
                                        <td><?php echo $total_general; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        <?php if ($page_index == count($pages) - 1): ?>
                            <p class="amount-text">Arrêté le présent état de paiement à la somme de <?php echo strtoupper(numberToWords($total_general)); ?> (<?php echo $total_general; ?>) Francs CFA</p>
                            <div class="signatures text-end">LE CMAP<br>Signataire 1</div>
                        <?php endif; ?>
                        <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                        <?php if ($page_index > 0): ?>
                            </div>
                        <?php endif; ?>
                        <?php $previous_total += $page_total; ?>
                    <?php endforeach; ?>
                </div>

                <!-- État de Délibération -->
                <div class="document-section page-break" id="etat-deliberation">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ÉTAT DE PAIEMENT N°</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <?php
                    $items_per_page = 20;
                    $total_general = 0;
                    $previous_total = 0;
                    $pages = array_chunk($participants, $items_per_page);

                    foreach ($pages as $page_index => $page_participants):
                        if ($page_index > 0): ?>
                            <div class="document-section page-break">
                                <div class="document-header row">
                                    <div class="col-6 header-left">
                                        <p>RÉPUBLIQUE DU BÉNIN</p>
                                        <p class="asterisks">********</p>
                                        <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                                        <p class="asterisks">********</p>
                                        <p>DIRECTION DES PROGRAMMES</p>
                                        <p class="asterisks">********</p>
                                        <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                                        <p class="asterisks">********</p>
                                    </div>
                                    <div class="col-6 header-right">
                                        <p><?php echo $date_full; ?></p>
                                        <h4>ÉTAT DE PAIEMENT N° (SUITE)</h4>
                                        <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                                        <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                                        <p class="header-centre"><?php echo $centre; ?></p>
                                        <p class="header-full-reference"><?php echo $full_reference; ?></p>
                                    </div>
                                </div>
                        <?php endif; ?>
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th width="10%">N°</th>
                                    <th width="20%">NOM ET PRENOMS</th>
                                    <th width="15%">QUALITE</th>
                                    <th width="10%">TAUX PAR JOUR</th>
                                    <th width="10%">NOMBRE DE JOURS</th>
                                    <th width="15%">MONTANT</th>
                                    <th width="10%">BANQUE</th>
                                    <th width="10%">RIB</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($page_index > 0): ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="5">REPORT</td>
                                        <td><?php echo $previous_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                                <?php
                                $page_total = 0;
                                foreach ($page_participants as $index => $p):
                                    $taux = $p['taux_journalier_copie'] ?? 0;
                                    $jours = $p['nombre_jours_copies'] ?? 0;
                                    $deplacement = ($p['frais_deplacement_journalier'] ?? 0) * ($p['nombre_jours_deplacement'] ?? 0);
                                    $montant = ($taux * $jours) + $deplacement;
                                    $page_total += $montant;
                                    $total_general += $montant;
                                    $compte = getComptePrincipal($p['id'], $comptes);
                                ?>
                                    <tr>
                                        <td><?php echo ($page_index * $items_per_page + $index + 1); ?></td>
                                        <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                        <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                        <td><?php echo $taux; ?></td>
                                        <td><?php echo $jours; ?></td>
                                        <td><?php echo $montant; ?></td>
                                        <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($page_index < count($pages) - 1): ?>
                                    <tr class="report-row">
                                        <td colspan="5">A REPORTER</td>
                                        <td><?php echo $previous_total + $page_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php else: ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="5">TOTAL</td>
                                        <td><?php echo $total_general; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        <?php if ($page_index == count($pages) - 1): ?>
                            <p class="amount-text">Arrêté le présent état de paiement à la somme de <?php echo strtoupper(numberToWords($total_general)); ?> (<?php echo $total_general; ?>) Francs CFA</p>
                            <div class="signatures text-end">LE CMAP<br>Signataire 1</div>
                        <?php endif; ?>
                        <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                        <?php if ($page_index > 0): ?>
                            </div>
                        <?php endif; ?>
                        <?php $previous_total += $page_total; ?>
                    <?php endforeach; ?>
                </div>

                <!-- État de Correction -->
                <div class="document-section page-break" id="etat-correction">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ÉTAT DE PAIEMENT N°</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <?php
                    $items_per_page = 20;
                    $total_general = 0;
                    $previous_total = 0;
                    $pages = array_chunk($participants, $items_per_page);

                    foreach ($pages as $page_index => $page_participants):
                        if ($page_index > 0): ?>
                            <div class="document-section page-break">
                                <div class="document-header row">
                                    <div class="col-6 header-left">
                                        <p>RÉPUBLIQUE DU BÉNIN</p>
                                        <p class="asterisks">********</p>
                                        <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                                        <p class="asterisks">********</p>
                                        <p>DIRECTION DES PROGRAMMES</p>
                                        <p class="asterisks">********</p>
                                        <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                                        <p class="asterisks">********</p>
                                    </div>
                                    <div class="col-6 header-right">
                                        <p><?php echo $date_full; ?></p>
                                        <h4>ÉTAT DE PAIEMENT N° (SUITE)</h4>
                                        <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                                        <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                                        <p class="header-centre"><?php echo $centre; ?></p>
                                        <p class="header-full-reference"><?php echo $full_reference; ?></p>
                                    </div>
                                </div>
                        <?php endif; ?>
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th width="8%">N° D'ORDRE</th>
                                    <th width="15%">NOM ET PRENOMS</th>
                                    <th width="10%">QUALITE</th>
                                    <th width="8%">TAUX/ COPIE</th>
                                    <th width="8%">NBRE DE COPIES</th>
                                    <th width="10%">FRAIS D'ENTRETIEN ET DEPLA/ JOUR</th>
                                    <th width="8%">NBRE /JOUR</th>
                                    <th width="10%">INDEMNITES FORFAITAIRE</th>
                                    <th width="10%">MONTANT</th>
                                    <th width="8%">BANQUE</th>
                                    <th width="8%">RIB</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($page_index > 0): ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="8">REPORT</td>
                                        <td><?php echo $previous_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                                <?php
                                $page_total = 0;
                                foreach ($page_participants as $index => $p):
                                    $taux = $p['taux_journalier_copie'] ?? 0;
                                    $copies = $p['nombre_jours_copies'] ?? 0;
                                    $frais_entretien = $p['frais_deplacement_journalier'] ?? 0;
                                    $jours_deplacement = $p['nombre_jours_deplacement'] ?? 0;
                                    $forfait = $p['forfait'] ?? 0;
                                    $montant = ($taux * $copies) + $forfait + ($frais_entretien * $jours_deplacement);
                                    $page_total += $montant;
                                    $total_general += $montant;
                                    $compte = getComptePrincipal($p['id'], $comptes);
                                ?>
                                    <tr>
                                        <td><?php echo ($page_index * $items_per_page + $index + 1); ?></td>
                                        <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                        <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                        <td><?php echo $taux; ?></td>
                                        <td><?php echo $copies; ?></td>
                                        <td><?php echo $frais_entretien; ?></td>
                                        <td><?php echo $jours_deplacement; ?></td>
                                        <td><?php echo $forfait; ?></td>
                                        <td><?php echo $montant; ?></td>
                                        <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($page_index < count($pages) - 1): ?>
                                    <tr class="report-row">
                                        <td colspan="8">A REPORTER</td>
                                        <td><?php echo $previous_total + $page_total; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php else: ?>
                                    <tr class="carry-forward-row">
                                        <td colspan="8">TOTAL</td>
                                        <td><?php echo $total_general; ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                        <?php if ($page_index == count($pages) - 1): ?>
                            <p class="amount-text">Arrêté le présent état de paiement à la somme de <?php echo strtoupper(numberToWords($total_general)); ?> (<?php echo $total_general; ?>) Francs CFA</p>
                            <div class="signatures text-end">LE CMAP<br>Signataire 1</div>
                        <?php endif; ?>
                        <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                        <?php if ($page_index > 0): ?>
                            </div>
                        <?php endif; ?>
                        <?php $previous_total += $page_total; ?>
                    <?php endforeach; ?>
                </div>

                <!-- Ordres de Virements -->
                <div class="document-section page-break" id="ordres-virements">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ORDRE DE VIREMENT UBA</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="10%">N°</th>
                                <th width="30%">NOM ET PRENOMS</th>
                                <th width="20%">QUALITE</th>
                                <th width="15%">MONTANT</th>
                                <th width="15%">BANQUE</th>
                                <th width="10%">RIB</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total = 0;
                            foreach ($participants as $index => $p):
                                $taux = $p['taux_journalier_copie'] ?? 0;
                                $jours = $p['nombre_jours_copies'] ?? 0;
                                $forfait = $p['forfait'] ?? 0;
                                $deplacement = ($p['frais_deplacement_journalier'] ?? 0) * ($p['nombre_jours_deplacement'] ?? 0);
                                $montant = ($taux * $jours) + $forfait + $deplacement;
                                $total += $montant;
                                $compte = getComptePrincipal($p['id'], $comptes);
                                if (($compte['banque'] ?? '') !== 'UBA') continue;
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                    <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                    <td><?php echo $montant; ?></td>
                                    <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="carry-forward-row">
                                <td colspan="3">TOTAL</td>
                                <td><?php echo $total; ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="amount-text">Arrêté le présent ordre de virement à la somme de <?php echo strtoupper(numberToWords($total)); ?> (<?php echo $total; ?>) Francs CFA</p>
                    <div class="signatures text-end">LE CCOM<br>Signataire 1</div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>

                <!-- Ordres de Virements BOA -->
                <div class="document-section page-break" id="ordres-virements-boa">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>ORDRE DE VIREMENT BOA</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="10%">N°</th>
                                <th width="30%">NOM ET PRENOMS</th>
                                <th width="20%">QUALITE</th>
                                <th width="15%">MONTANT</th>
                                <th width="15%">BANQUE</th>
                                <th width="10%">RIB</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total = 0;
                            foreach ($participants as $index => $p):
                                $taux = $p['taux_journalier_copie'] ?? 0;
                                $jours = $p['nombre_jours_copies'] ?? 0;
                                $forfait = $p['forfait'] ?? 0;
                                $deplacement = ($p['frais_deplacement_journalier'] ?? 0) * ($p['nombre_jours_deplacement'] ?? 0);
                                $montant = ($taux * $jours) + $forfait + $deplacement;
                                $total += $montant;
                                $compte = getComptePrincipal($p['id'], $comptes);
                                if (($compte['banque'] ?? '') !== 'BOA') continue;
                            ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                    <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                    <td><?php echo $montant; ?></td>
                                    <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="carry-forward-row">
                                <td colspan="3">TOTAL</td>
                                <td><?php echo $total; ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="amount-text">Arrêté le présent ordre de virement à la somme de <?php echo strtoupper(numberToWords($total)); ?> (<?php echo $total; ?>) Francs CFA</p>
                    <div class="signatures text-end">LE CCOM<br>Signataire 1</div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>

                <!-- Synthèse des Ordres de Virement -->
                <div class="document-section page-break" id="synthese-virements">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>SYNTHÈSE DES ORDRES DE VIREMENT</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="20%">ELEMENT</th>
                                <th width="7%">Atlantique Banque</th>
                                <th width="7%">BIIC</th>
                                <th width="7%">BOA</th>
                                <th width="7%">BSIC</th>
                                <th width="7%">CCP</th>
                                <th width="7%">CORIS BANK</th>
                                <th width="7%">ECOBANK</th>
                                <th width="7%">NSIA</th>
                                <th width="7%">ORABANK</th>
                                <th width="7%">SGB</th>
                                <th width="7%">UBA</th>
                                <th width="10%">MONTANT TOTAL</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $banques = [
                                'Atlantique Banque' => 0, 'BIIC' => 0, 'BOA' => 0, 'BSIC' => 0, 'CCP' => 0,
                                'CORIS BANK' => 0, 'ECOBANK' => 0, 'NSIA' => 0, 'ORABANK' => 0, 'SGB' => 0, 'UBA' => 0
                            ];
                            $total_general = 0;
                            foreach ($participants as $p) {
                                $taux = $p['taux_journalier_copie'] ?? 0;
                                $jours = $p['nombre_jours_copies'] ?? 0;
                                $forfait = $p['forfait'] ?? 0;
                                $deplacement = ($p['frais_deplacement_journalier'] ?? 0) * ($p['nombre_jours_deplacement'] ?? 0);
                                $montant = ($taux * $jours) + $forfait + $deplacement;
                                $compte = getComptePrincipal($p['id'], $comptes);
                                $banque = $compte['banque'] ?? 'Sans banque';
                                if (isset($banques[$banque])) {
                                    $banques[$banque] += $montant;
                                }
                                $total_general += $montant;
                            }
                            ?>
                            <tr>
                                <td>INDEMNITÉS ET FRAIS D’ENTRETIEN AUX MEMBRES</td>
                                <td><?php echo $banques['Atlantique Banque']; ?></td>
                                <td><?php echo $banques['BIIC']; ?></td>
                                <td><?php echo $banques['BOA']; ?></td>
                                <td><?php echo $banques['BSIC']; ?></td>
                                <td><?php echo $banques['CCP']; ?></td>
                                <td><?php echo $banques['CORIS BANK']; ?></td>
                                <td><?php echo $banques['ECOBANK']; ?></td>
                                <td><?php echo $banques['NSIA']; ?></td>
                                <td><?php echo $banques['ORABANK']; ?></td>
                                <td><?php echo $banques['SGB']; ?></td>
                                <td><?php echo $banques['UBA']; ?></td>
                                <td><?php echo $total_general; ?></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="signatures text-end">LE CMAP<br>Signataire 1</div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>

                <!-- Fichier des RIB -->
                <div class="document-section page-break" id="fichier-rib">
                    <div class="document-header row">
                        <div class="col-6 header-left">
                            <p>RÉPUBLIQUE DU BÉNIN</p>
                            <p class="asterisks">********</p>
                            <p>MINISTÈRE DES AFFAIRES SOCIALES</p>
                            <p class="asterisks">********</p>
                            <p>DIRECTION DES PROGRAMMES</p>
                            <p class="asterisks">********</p>
                            <p>SERVICE ADMINISTRATIF ET FINANCIER</p>
                            <p class="asterisks">********</p>
                        </div>
                        <div class="col-6 header-right">
                            <p><?php echo $date_full; ?></p>
                            <h4>FICHIER DES RIB</h4>
                            <p class="header-subtitle">DES INDEMNITÉS ET FRAIS D’ENTRETIEN ACCORDÉS AUX MEMBRES DE LA COMMISSION CHARGÉE DE...</p>
                            <p class="header-journee">JOURNÉE: MARDI 29 AOÛT 2023</p>
                            <p class="header-centre"><?php echo $centre; ?></p>
                            <p class="header-full-reference"><?php echo $full_reference; ?></p>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th width="10%">N°</th>
                                <th width="40%">NOM ET PRENOMS</th>
                                <th width="20%">QUALITE</th>
                                <th width="15%">BANQUE</th>
                                <th width="15%">NUMÉRO DE COMPTE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($participants as $index => $p): ?>
                                <?php $compte = getComptePrincipal($p['id'], $comptes); ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars($p['nom']); ?></td>
                                    <td><?php echo htmlspecialchars($p['titre']); ?></td>
                                    <td><?php echo htmlspecialchars($compte['banque'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($compte['numero_compte'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="signatures text-end">LE CCOM<br>Signataire 1</div>
                    <button onclick="window.print()" class="btn btn-primary no-print document-button"><span>Imprimer</span></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <a href="/plateforme_paiements/pages/dashboard.php" class="btn btn-outline-secondary mb-3 no-print">Retour au tableau de bord</a>
    </div>

    <script>
        function downloadAllDocuments() {
            const element = document.createElement('div');
            element.appendChild(document.getElementById('note-service').cloneNode(true));
            element.appendChild(document.getElementById('attestation-collective').cloneNode(true));
            element.appendChild(document.getElementById('etat-paiement-cdna').cloneNode(true));
            element.appendChild(document.getElementById('etat-deliberation').cloneNode(true));
            element.appendChild(document.getElementById('etat-correction').cloneNode(true));
            element.appendChild(document.getElementById('ordres-virements').cloneNode(true));
            element.appendChild(document.getElementById('ordres-virements-boa').cloneNode(true));
            element.appendChild(document.getElementById('synthese-virements').cloneNode(true));
            element.appendChild(document.getElementById('fichier-rib').cloneNode(true));

            element.querySelectorAll('.no-print').forEach(btn => btn.remove());

            const opt = {
                margin: 1,
                filename: 'documents_paiements.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'cm', format: 'a4', orientation: 'landscape' }
            };
            html2pdf().from(element).set(opt).save();
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/footer.php'; ?>
</body>
</html>