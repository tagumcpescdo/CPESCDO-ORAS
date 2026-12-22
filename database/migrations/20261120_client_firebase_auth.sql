USE schedpro;

ALTER TABLE clients
  ADD COLUMN firebase_uid VARCHAR(128) NULL AFTER password_hash,
  ADD UNIQUE KEY uq_clients_firebase_uid (firebase_uid);
