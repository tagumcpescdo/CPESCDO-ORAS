ALTER TABLE admins
  ADD COLUMN division ENUM('career','employment','training','planning') NULL AFTER role;
