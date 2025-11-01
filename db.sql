-- 1. Convertir periode_execution si nécessaire (DD/MM/YYYY ou texte vers DATE)
UPDATE activites
SET periode_execution = STR_TO_DATE(periode_execution, '%d/%m/%Y')
WHERE periode_execution REGEXP '^[0-3][0-9]/[0-1][0-9]/[0-9]{4}$'
  AND periode_execution IS NOT NULL;

-- 2. Modifier periode_execution en DATE
ALTER TABLE activites
MODIFY COLUMN periode_execution DATE NOT NULL;

-- 3. Supprimer colonnes inutiles de activites
ALTER TABLE activites
DROP COLUMN IF EXISTS premier_responsable_titre,
DROP COLUMN IF EXISTS premier_responsable_nom,
DROP COLUMN IF EXISTS organisateur_titre,
DROP COLUMN IF EXISTS organisateur_nom,
DROP COLUMN IF EXISTS financier_titre,
DROP COLUMN IF EXISTS financier_nom,
DROP COLUMN IF EXISTS description;

-- 4. Supprimer diplome de participants
ALTER TABLE participants
DROP COLUMN IF EXISTS diplome;

-- 5. Créer table documents si absente
CREATE TABLE IF NOT EXISTS documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    activite_id INT,
    participant_id INT,
    type VARCHAR(50) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (activite_id) REFERENCES activites(id) ON DELETE CASCADE,
    FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
);

-- 6. Vérifier et recréer clés étrangères
ALTER TABLE roles_activites
DROP FOREIGN KEY IF EXISTS roles_activites_ibfk_1,
DROP FOREIGN KEY IF EXISTS roles_activites_ibfk_2;

ALTER TABLE roles_activites
ADD CONSTRAINT roles_activites_ibfk_1 FOREIGN KEY (activite_id) REFERENCES activites(id) ON DELETE CASCADE,
ADD CONSTRAINT roles_activites_ibfk_2 FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE;

ALTER TABLE comptes_bancaires
DROP FOREIGN KEY IF EXISTS comptes_bancaires_ibfk_1;

ALTER TABLE comptes_bancaires
ADD CONSTRAINT comptes_bancaires_ibfk_1 FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE;

-- 7. Créer tables si absentes
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
);

CREATE TABLE IF NOT EXISTS activites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(255) NOT NULL,
    periode_execution DATE NOT NULL,
    centre VARCHAR(100) NOT NULL,
    note_generatrice TEXT
);

CREATE TABLE IF NOT EXISTS participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    matricule_ifu VARCHAR(50) NOT NULL UNIQUE,
    nom VARCHAR(100) NOT NULL,
    diplome VARCHAR(100),
    date_naissance DATE NOT NULL,
    lieu_naissance VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS roles_activites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    activite_id INT NOT NULL,
    participant_id INT NOT NULL,
    titre VARCHAR(100) NOT NULL,
    nombre_jours_copies INT DEFAULT 0,
    taux_journalier_copie DECIMAL(10,2) DEFAULT 0,
    forfait DECIMAL(10,2) DEFAULT 0,
    FOREIGN KEY (activite_id) REFERENCES activites(id) ON DELETE CASCADE,
    FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS comptes_bancaires (
    id INT AUTO_INCREMENT PRIMARY KEY,
    participant_id INT NOT NULL,
    banque VARCHAR(100) NOT NULL,
    numero_compte VARCHAR(50) NOT NULL,
    rib_path VARCHAR(255),
    FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
);

-- 8. Insérer utilisateur par défaut
INSERT INTO users (username, password)
SELECT 'admin', '$2y$10$J8pL5yZ8yY9z9k1z9y9z9eJ9z9y9z9y9z9y9z9y9z9y9z9y9z9y9z'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'admin');

-- 9. Nettoyer données orphelines
DELETE FROM roles_activites
WHERE activite_id NOT IN (SELECT id FROM activites)
   OR participant_id NOT IN (SELECT id FROM participants);

DELETE FROM comptes_bancaires
WHERE participant_id NOT IN (SELECT id FROM participants);

DELETE FROM documents
WHERE (activite_id IS NOT NULL AND activite_id NOT IN (SELECT id FROM activites))
   OR (participant_id IS NOT NULL AND participant_id NOT IN (SELECT id FROM participants));

