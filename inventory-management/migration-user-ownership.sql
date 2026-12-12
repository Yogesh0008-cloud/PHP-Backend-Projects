-- Back up the inventory_management database before running this migration.
USE inventory_management;

ALTER TABLE products
  ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER unit_price,
  ADD CONSTRAINT fk_products_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT;

ALTER TABLE stock_movements
  ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER product_id,
  ADD CONSTRAINT fk_movements_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT;

-- Existing rows remain NULL because their original creators are unknown.
-- Admins can view legacy rows; staff can view only products they create.
