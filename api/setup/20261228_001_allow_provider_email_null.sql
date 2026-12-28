-- Allow provider accounts to be created without an email address.
-- Safe to run again if the column is already nullable.
ALTER TABLE users
    MODIFY COLUMN email VARCHAR(254) NULL;
