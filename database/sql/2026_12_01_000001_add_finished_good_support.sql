-- 1. users.role: dari ENUM('admin','scanner') menjadi VARCHAR(50)
ALTER TABLE users
  MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'scanner';

-- 2. locations: kolom category + unique & index baru
ALTER TABLE locations
  ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT 'raw_material' AFTER plant_id,
  ADD UNIQUE INDEX locations_plant_category_name_unique (plant_id, category, name),
  ADD INDEX locations_category_active_plant_idx (category, is_active, plant_id);

-- Unique lama dibuang setelah unique baru ada
ALTER TABLE locations
  DROP INDEX locations_plant_id_name_unique;

-- 3. scan_results
ALTER TABLE scan_results
  ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT 'raw_material' AFTER sto_code_id,
  ADD INDEX scan_results_sto_cat_created_idx (sto_code_id, category, created_at),
  ADD INDEX scan_results_sto_cat_dup_idx (sto_code_id, category, barcode_material, plant_id, location_id),
  ADD INDEX scan_results_user_cat_created_idx (user_id, category, created_at);

-- 4. material_double_validations
ALTER TABLE material_double_validations
  ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT 'raw_material' AFTER sto_code_id,
  ADD UNIQUE INDEX material_double_cat_unique_group (sto_code_id, category, barcode_material, plant_id, location_id);

ALTER TABLE material_double_validations
  DROP INDEX material_double_unique_group;

-- 5. barcode_delete_histories
ALTER TABLE barcode_delete_histories
  ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT 'raw_material' AFTER sto_code_id,
  ADD INDEX barcode_delete_cat_deleted_idx (category, deleted_at);