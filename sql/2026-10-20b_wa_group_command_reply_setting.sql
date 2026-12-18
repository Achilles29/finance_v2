ALTER TABLE wa_group_map
  ADD COLUMN IF NOT EXISTS allow_commands TINYINT(1) NOT NULL DEFAULT 1
  COMMENT 'Allow interactive incoming group report commands' AFTER is_active;
