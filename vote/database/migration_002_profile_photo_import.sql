-- ============================================================
-- Migration 002 — run this if you already created the database
-- from the original schema.sql and don't want to lose your data.
--
-- Adds:
--   voters:     email, phone, academic_level, section,
--               primary_interest, assigned_track
--   candidates: photo_path
--
-- Safe to run once. If a column already exists you'll get a
-- harmless "Duplicate column name" error for that line only —
-- just skip it and continue with the rest.
-- ============================================================

USE it_club_voting;

ALTER TABLE voters
  ADD COLUMN email VARCHAR(150) NULL AFTER password_hash,
  ADD COLUMN phone VARCHAR(30) NULL AFTER email,
  ADD COLUMN academic_level VARCHAR(50) NULL AFTER phone,
  ADD COLUMN section VARCHAR(50) NULL AFTER academic_level,
  ADD COLUMN primary_interest VARCHAR(100) NULL AFTER section,
  ADD COLUMN assigned_track VARCHAR(100) NULL AFTER primary_interest;

ALTER TABLE candidates
  ADD COLUMN photo_path VARCHAR(255) NULL AFTER position;
