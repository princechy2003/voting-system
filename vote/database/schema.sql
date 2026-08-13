-- ============================================================
-- IT CLUB ELECTION 2026 - VOTING SYSTEM
-- Database Schema (Phase 1)
-- ============================================================

CREATE DATABASE IF NOT EXISTS it_club_voting
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE it_club_voting;

-- ------------------------------------------------------------
-- ADMINS
-- Separate table so admin credentials are never mixed with
-- voter accounts and are not hardcoded in PHP files.
-- ------------------------------------------------------------
CREATE TABLE admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- VOTERS
-- Identity + voting STATUS only. No link to vote content.
-- ------------------------------------------------------------
CREATE TABLE voters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    academic_level VARCHAR(50) NULL,
    section VARCHAR(50) NULL,
    primary_interest VARCHAR(100) NULL,
    assigned_track VARCHAR(100) NULL,
    has_voted TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_has_voted (has_voted)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- CANDIDATES
-- ------------------------------------------------------------
CREATE TABLE candidates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    candidate_name VARCHAR(150) NOT NULL,
    position ENUM('president','vice_president','secretary','treasurer','pr') NOT NULL,
    photo_path VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_position (position)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- VOTES
-- Deliberately contains NO voter_id / username / member_id.
-- This is the anonymity boundary: voter identity lives only
-- in `voters`, vote content lives only here, and the two are
-- never joined anywhere in the application.
-- ------------------------------------------------------------
CREATE TABLE votes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    president_candidate_id INT UNSIGNED NOT NULL,
    vice_president_candidate_id INT UNSIGNED NOT NULL,
    secretary_candidate_id INT UNSIGNED NOT NULL,
    treasurer_candidate_id INT UNSIGNED NOT NULL,
    pr_candidate_id INT UNSIGNED NOT NULL,
    voted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vote_president FOREIGN KEY (president_candidate_id) REFERENCES candidates(id),
    CONSTRAINT fk_vote_vp FOREIGN KEY (vice_president_candidate_id) REFERENCES candidates(id),
    CONSTRAINT fk_vote_secretary FOREIGN KEY (secretary_candidate_id) REFERENCES candidates(id),
    CONSTRAINT fk_vote_treasurer FOREIGN KEY (treasurer_candidate_id) REFERENCES candidates(id),
    CONSTRAINT fk_vote_pr FOREIGN KEY (pr_candidate_id) REFERENCES candidates(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Seed data (safe to delete): one admin + sample candidates.
-- Default admin password is "ChangeMe123!" — CHANGE IT after
-- first login. Hash below was generated with password_hash().
-- ------------------------------------------------------------
INSERT INTO admins (username, password_hash) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
-- NOTE: the hash above is a PLACEHOLDER. Run:
--   php -r "echo password_hash('YourNewPassword', PASSWORD_DEFAULT);"
-- and UPDATE admins SET password_hash='...' WHERE username='admin';
-- before going live. See README.md.

INSERT INTO candidates (candidate_name, position) VALUES
('Candidate A', 'president'),
('Candidate B', 'president'),
('Candidate C', 'president'),
('Candidate A', 'vice_president'),
('Candidate B', 'vice_president'),
('Candidate A', 'secretary'),
('Candidate B', 'secretary'),
('Candidate A', 'treasurer'),
('Candidate B', 'treasurer'),
('Candidate A', 'pr'),
('Candidate B', 'pr');
