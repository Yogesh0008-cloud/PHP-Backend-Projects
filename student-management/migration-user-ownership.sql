-- Back up the student_management database before running this migration.
USE student_management;

ALTER TABLE students
  ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER phone,
  ADD CONSTRAINT fk_students_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT;

-- Existing rows remain NULL because their original creator is unknown.
-- Admins can view legacy rows; staff can view only their own new rows.
